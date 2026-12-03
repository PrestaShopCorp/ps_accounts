<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */

namespace PrestaShop\Module\PsAccounts\Account\Session\Firebase;

use PrestaShop\Module\PsAccounts\Account\Exception\RefreshTokenException;
use PrestaShop\Module\PsAccounts\Account\Session\SessionInterface;
use PrestaShop\Module\PsAccounts\Account\StatusManager;
use PrestaShop\Module\PsAccounts\Account\Token\Token;
use PrestaShop\Module\PsAccounts\Repository\ConfigurationRepository;

class OwnerSession extends FirebaseSession implements SessionInterface
{
    /**
     * Default minimum delay in seconds between two refreshes forced to read an unverified email again
     * (ACC-3755), when the module configuration doesn't set ps_accounts.email_verified_refresh_delay.
     *
     * @var int
     */
    const DEFAULT_EMAIL_VERIFIED_REFRESH_DELAY = 300;

    /**
     * Per shop (cloud shop id), after a refresh that stored no new user token: time before which accounts-api
     * isn't asked again for one, and the stored token that refresh left in place (not served until then).
     * Kept in memory: it only lasts as long as the PHP process (a request, or a CLI worker), at most a cache lifetime.
     *
     * @var array<string, array{until: int, token: string}>
     */
    protected static $noTokenReturned = [];

    /**
     * Number of user token writes in this PHP process: tells whether a refresh stored anything
     * (the owner session that refreshes may not be the instance that writes).
     *
     * @var int
     */
    protected static $tokenWrites = 0;

    /**
     * @var ConfigurationRepository
     */
    protected $configurationRepository;

    /**
     * @var int
     */
    protected $tokenExpirationLeeway;

    /**
     * @var int
     */
    protected $emailVerifiedRefreshDelay;

    /**
     * @param ConfigurationRepository $configurationRepository
     * @param \PrestaShop\Module\PsAccounts\Account\Session\ShopSession $shopSession
     * @param int $tokenExpirationLeeway tolerance in seconds when checking
     *                                   the local token expiration before deciding to refresh it
     * @param int|null $emailVerifiedRefreshDelay minimum delay in seconds between two refreshes
     *                                            forced to read an unverified email again (0: no delay,
     *                                            null: DEFAULT_EMAIL_VERIFIED_REFRESH_DELAY)
     */
    public function __construct(
        ConfigurationRepository $configurationRepository,
        \PrestaShop\Module\PsAccounts\Account\Session\ShopSession $shopSession,
        $tokenExpirationLeeway = 0,
        $emailVerifiedRefreshDelay = null
    ) {
        $this->configurationRepository = $configurationRepository;
        $this->tokenExpirationLeeway = (int) $tokenExpirationLeeway;
        $this->emailVerifiedRefreshDelay = null === $emailVerifiedRefreshDelay
            ? self::DEFAULT_EMAIL_VERIFIED_REFRESH_DELAY
            : (int) $emailVerifiedRefreshDelay;

        parent::__construct($shopSession);
    }

    /**
     * The stored token, served only to its point of contact: a token kept without point of contact,
     * or for a previous one, is not served; nor is a token a refresh left in place lately
     * (e.g. the previous point of contact's one, kept while the status can't be read).
     *
     * @return Token
     */
    public function getToken()
    {
        $token = $this->getStoredToken();

        if (!$this->tokenBelongsTo($token, (string) $this->getStatusManager()->getPointOfContactUuid())
            || $this->leftInPlaceByRefresh($token)
        ) {
            return new Token('');
        }

        return $token;
    }

    /**
     * The user token always belongs to the current point of contact
     * (accounts-api issues it with the point of contact uuid as subject):
     * - without a point of contact, there is no user token to get: don't call accounts-api;
     * - a token of another point of contact is never served.
     *
     * In both cases an empty token is returned without exception, whatever $throw:
     * as on main, where accounts-api returned no token of the point of contact.
     * A stored token a refresh left in place isn't served either (see getToken()): whose token it is can't be told.
     *
     * @param bool $forceRefresh
     * @param bool $throw
     * @param array $scope
     * @param array $audience
     *
     * @return Token
     *
     * @throws RefreshTokenException
     */
    public function getValidToken($forceRefresh = false, $throw = true, array $scope = [], array $audience = [])
    {
        if (!$this->resolvePointOfContactUuid()) {
            return new Token('');
        }

        return parent::getValidToken($forceRefresh, $throw, $scope, $audience);
    }

    /**
     * @param string $refreshToken
     * @param array $scope
     * @param array $audience
     *
     * @return Token
     *
     * @throws RefreshTokenException
     */
    public function refreshToken($refreshToken = null, array $scope = [], array $audience = [])
    {
        // a refresh stored no new token lately: don't ask accounts-api again before a cache lifetime
        // (unlike Session's refresh errors, this one is per shop: multistore iterates over shops)
        $cloudShopId = (string) $this->getStatusManager()->getCloudShopId();
        if (isset(self::$noTokenReturned[$cloudShopId]) && time() < self::$noTokenReturned[$cloudShopId]['until']) {
            return $this->getToken();
        }

        $tokenWrites = self::$tokenWrites;
        $token = parent::refreshToken($refreshToken, $scope, $audience);
        $storedToken = (string) $this->getStoredToken();

        // judged on whether a token was written, not on the local clock, which may be off,
        // nor on its value: an ID token issued twice within a second is the same
        if ('' === $storedToken || $tokenWrites === self::$tokenWrites) {
            self::$noTokenReturned[$cloudShopId] = [
                'until' => time() + StatusManager::CACHE_TTL,
                'token' => $storedToken,
            ];
        } else {
            unset(self::$noTokenReturned[$cloudShopId]);
        }

        return $token;
    }

    /**
     * @param Token $token
     *
     * @return bool
     */
    protected function leftInPlaceByRefresh(Token $token)
    {
        $cloudShopId = (string) $this->getStatusManager()->getCloudShopId();

        return '' !== (string) $token
            && isset(self::$noTokenReturned[$cloudShopId])
            && time() < self::$noTokenReturned[$cloudShopId]['until']
            && (string) $token === self::$noTokenReturned[$cloudShopId]['token'];
    }

    /**
     * @return void
     */
    public static function resetNoTokenReturned()
    {
        self::$noTokenReturned = [];
    }

    /**
     * @return bool
     */
    public function isEmailVerified()
    {
        $hadStoredToken = '' !== (string) $this->getStoredToken();

        $pointOfContactUuid = $this->resolvePointOfContactUuid();
        if (!$pointOfContactUuid) {
            return false;
        }

        // the previous point of contact's token was just cleaned up: get the new one's, then read it as usual.
        // Without stored token, no call as on main: e.g. after IdentifyContactHandler's cleanup,
        // the new point of contact's token is only got by the next getValidToken()
        if ($hadStoredToken && '' === (string) $this->getStoredToken()) {
            $this->getValidToken(false, false);
        }

        return parent::isEmailVerified();
    }

    /**
     * An unverified email is read again from a new token at most once per delay, per shop
     * (the configuration is per shop): each refresh calls accounts-api /tokens, which issues two Firebase tokens,
     * and isEmailVerified() is called on every page by consumer modules (ACC-3755).
     * The date is kept in configuration, not in memory, to hold across PHP requests; it expires by itself.
     *
     * @return bool
     */
    protected function isEmailVerifiedRefreshDue()
    {
        // no throttle rather than a fatal error (see canStoreEmailVerifiedRefreshDate())
        if (!$this->canStoreEmailVerifiedRefreshDate()) {
            return true;
        }

        $refreshedAt = $this->configurationRepository->getEmailVerifiedRefreshedAt();
        $now = time();

        // a date in the future: the clock was set back since, don't wait for it to catch up
        return null === $refreshedAt
            || $now - $refreshedAt >= $this->emailVerifiedRefreshDelay
            || $now < $refreshedAt;
    }

    /**
     * @return void
     */
    protected function markEmailVerifiedRefresh()
    {
        if ($this->canStoreEmailVerifiedRefreshDate()) {
            $this->configurationRepository->updateEmailVerifiedRefreshedAt(time());
        }
    }

    /**
     * During a module upgrade, a ConfigurationRepository loaded earlier in the request from the previous
     * version's files may lack the methods this class calls (see CLAUDE.md, PS 9 upgrade hazards).
     *
     * @return bool
     */
    protected function canStoreEmailVerifiedRefreshDate()
    {
        /* @phpstan-ignore-next-line always true on this version's files, not on a previous version's */
        return method_exists($this->configurationRepository, 'getEmailVerifiedRefreshedAt')
            /* @phpstan-ignore-next-line */
            && method_exists($this->configurationRepository, 'updateEmailVerifiedRefreshedAt');
    }

    /**
     * Point of contact, after cleaning up a stored token that belongs to someone else.
     *
     * @return string empty when there is no point of contact
     */
    protected function resolvePointOfContactUuid()
    {
        $pointOfContactUuid = (string) $this->getStatusManager()->getPointOfContactUuid();

        if (!$this->tokenBelongsTo($this->getStoredToken(), $pointOfContactUuid)) {
            if ('' === (string) $this->getStatusManager()->getCloudShopId()) {
                // unknown or cleared status: the shop isn't identified, there is neither status to read
                // nor point of contact, the stored token is someone's from before
                $this->cleanup();
                $pointOfContactUuid = '';
            } else {
                // a stored token of another point of contact, or while the cached status names none:
                // either the stored token or the cached status is stale, tell from the status read again
                // (at most once per stored token: it is then either confirmed or cleaned up)
                $pointOfContactUuid = $this->refreshPointOfContactUuid();

                if (null === $pointOfContactUuid) {
                    // the status couldn't be read: the stored token is kept, but not served
                    $pointOfContactUuid = '';
                } elseif (!$this->tokenBelongsTo($this->getStoredToken(), $pointOfContactUuid)) {
                    $this->cleanup();
                }
            }
        }

        return $pointOfContactUuid;
    }

    /**
     * @return Token
     */
    protected function getStoredToken()
    {
        return new Token(
            $this->configurationRepository->getUserFirebaseIdToken(),
            $this->configurationRepository->getUserFirebaseRefreshToken(),
            $this->resolveTokenExpirationLeeway()
        );
    }

    /**
     * @return int
     */
    protected function resolveTokenExpirationLeeway()
    {
        $leeway = $this->configurationRepository->getTokenExpirationLeeway();

        return is_int($leeway) ? $leeway : $this->tokenExpirationLeeway;
    }

    /**
     * @return void
     */
    public function cleanup()
    {
        ++self::$tokenWrites;
        $this->configurationRepository->updateUserFirebaseIdAndRefreshToken('', '');

        // the previous point of contact's last forced refresh must not delay the next one's
        if ($this->canStoreEmailVerifiedRefreshDate()) {
            $this->configurationRepository->updateEmailVerifiedRefreshedAt(null);
        }
    }

    /**
     * @param string $token
     * @param string $refreshToken
     *
     * @return void
     */
    public function setToken($token, $refreshToken = null)
    {
        ++self::$tokenWrites;
        $this->configurationRepository->updateUserFirebaseIdAndRefreshToken($token, $refreshToken);
    }
}
