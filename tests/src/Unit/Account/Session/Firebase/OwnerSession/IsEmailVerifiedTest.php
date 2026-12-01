<?php

namespace PrestaShop\Module\PsAccounts\Tests\Unit\Account\Session\Firebase\OwnerSession;

use PrestaShop\Module\PsAccounts\Account\Session\Firebase;
use PrestaShop\Module\PsAccounts\Account\Token\Token;
use PrestaShop\Module\PsAccounts\Service\OAuth2\OAuth2Service;
use PrestaShop\Module\PsAccounts\Tests\TestCase;

/**
 * ACC-3755: an unverified email is read again from a new token at most once per delay (300 s by default),
 * not on every call: each refresh calls accounts-api /tokens.
 */
class IsEmailVerifiedTest extends TestCase
{
    use \PrestaShop\Module\PsAccounts\Tests\Unit\Account\Session\SessionHelpers;

    /**
     * @inject
     *
     * @var OAuth2Service
     */
    protected $oAuth2Service;

    /**
     * @test
     */
    public function itShouldRefreshUnverifiedEmailAtMostOncePerDelay()
    {
        $pointOfContactUuid = $this->faker->uuid;
        $session = $this->getMockedOwnerSession($pointOfContactUuid, false);

        $session->setToken((string) $this->makeUserToken($pointOfContactUuid, '+1 hour', ['email_verified' => false]));

        for ($i = 0; $i < 5; ++$i) {
            $this->assertFalse($session->isEmailVerified());
            // next PHP request: nothing kept in memory
            $this->resetRuntimeGuards($session);
        }

        $this->assertEquals(1, $this->countApiCalls('tokens'));
    }

    /**
     * @test
     */
    public function itShouldDetectVerifiedEmailOnceDelayIsOver()
    {
        $pointOfContactUuid = $this->faker->uuid;
        // the email has been verified since the stored token was issued
        $session = $this->getMockedOwnerSession($pointOfContactUuid, true);

        $session->setToken((string) $this->makeUserToken($pointOfContactUuid, '+1 hour', ['email_verified' => false]));
        $this->configurationRepository->updateEmailVerifiedRefreshedAt(time() - 299);

        $this->assertFalse($session->isEmailVerified());
        $this->assertEquals(0, $this->countApiCalls('tokens'));

        $this->configurationRepository->updateEmailVerifiedRefreshedAt(time() - 300);

        $this->assertTrue($session->isEmailVerified());
        $this->assertEquals(1, $this->countApiCalls('tokens'));

        // verified: no refresh anymore
        $this->configurationRepository->updateEmailVerifiedRefreshedAt(time() - 3600);
        $this->assertTrue($session->isEmailVerified());
        $this->assertEquals(1, $this->countApiCalls('tokens'));
    }

    /**
     * @test
     */
    public function itShouldNotRefreshVerifiedEmail()
    {
        $pointOfContactUuid = $this->faker->uuid;
        $session = $this->getMockedOwnerSession($pointOfContactUuid, true);

        $session->setToken((string) $this->makeUserToken($pointOfContactUuid, '+1 hour', ['email_verified' => true]));

        for ($i = 0; $i < 3; ++$i) {
            $this->assertTrue($session->isEmailVerified());
        }

        $this->assertEquals([], $this->apiCalls);
        $this->assertNull($this->configurationRepository->getEmailVerifiedRefreshedAt());
    }

    /**
     * @test
     */
    public function itShouldNotCallApiWithoutStoredToken()
    {
        $pointOfContactUuid = $this->faker->uuid;
        $session = $this->getMockedOwnerSession($pointOfContactUuid, false);

        for ($i = 0; $i < 3; ++$i) {
            $this->assertFalse($session->isEmailVerified());
        }

        $this->assertEquals([], $this->apiCalls);
        $this->assertNull($this->configurationRepository->getEmailVerifiedRefreshedAt());
    }

    /**
     * @test
     */
    public function itShouldThrottleFailedRefreshToo()
    {
        $pointOfContactUuid = $this->faker->uuid;
        $session = $this->getMockedFirebaseSession(
            Firebase\OwnerSession::class,
            $this->createResponse([], 500, true),
            $this->getMockedShopSession(new Token($this->makeJwtToken(new \DateTimeImmutable()))),
            $pointOfContactUuid
        );

        $session->setToken((string) $this->makeUserToken($pointOfContactUuid, '+1 hour', ['email_verified' => false]));

        $this->assertFalse($session->isEmailVerified());

        // next PHP request, the unverified token stored again in between (the failed refresh dropped it)
        $this->resetRuntimeGuards($session);
        $session->setToken((string) $this->makeUserToken($pointOfContactUuid, '+1 hour', ['email_verified' => false]));
        $this->assertFalse($session->isEmailVerified());

        $this->assertEquals(1, $this->countApiCalls('tokens'));
        $this->assertNotNull($this->configurationRepository->getEmailVerifiedRefreshedAt());
    }

    /**
     * @test
     */
    public function itShouldNotWaitForRefreshDateLeftInFutureByClockSetBack()
    {
        $pointOfContactUuid = $this->faker->uuid;
        $session = $this->getMockedOwnerSession($pointOfContactUuid, true);

        $session->setToken((string) $this->makeUserToken($pointOfContactUuid, '+1 hour', ['email_verified' => false]));
        $this->configurationRepository->updateEmailVerifiedRefreshedAt(time() + 3600);

        $this->assertTrue($session->isEmailVerified());
        $this->assertEquals(1, $this->countApiCalls('tokens'));
    }

    /**
     * @test
     */
    public function itShouldRefreshOnEveryCallWithoutDelay()
    {
        $pointOfContactUuid = $this->faker->uuid;
        $mockedSession = $this->getMockedOwnerSession($pointOfContactUuid, false);

        // same dependencies, configured with no delay (former behaviour)
        $session = $this->getMockBuilder(Firebase\OwnerSession::class)
            ->setConstructorArgs([
                $this->configurationRepository,
                $this->getMockedShopSession(new Token($this->makeJwtToken(new \DateTimeImmutable()))),
                0,
                0,
            ])
            ->setMethods(['getAccountsService', 'getStatusManager'])
            ->getMock();
        $session->method('getAccountsService')->willReturn($mockedSession->getAccountsService());
        $session->method('getStatusManager')->willReturn($this->mockedStatusManager);

        $session->setToken((string) $this->makeUserToken($pointOfContactUuid, '+1 hour', ['email_verified' => false]));

        $this->assertFalse($session->isEmailVerified());
        $this->assertFalse($session->isEmailVerified());

        $this->assertEquals(2, $this->countApiCalls('tokens'));
    }

    /**
     * @param string $pointOfContactUuid
     * @param bool $emailVerified email_verified claim of the tokens issued by accounts-api
     *
     * @return Firebase\OwnerSession
     */
    private function getMockedOwnerSession($pointOfContactUuid, $emailVerified)
    {
        return $this->getMockedFirebaseSession(
            Firebase\OwnerSession::class,
            $this->createTokensResponse(
                $this->makeUserToken($pointOfContactUuid, '+1 hour', ['email_verified' => $emailVerified])
            ),
            $this->getMockedShopSession(new Token($this->makeJwtToken(new \DateTimeImmutable()))),
            $pointOfContactUuid
        );
    }

    /**
     * @param Firebase\OwnerSession $session
     *
     * @return void
     */
    private function resetRuntimeGuards($session)
    {
        $session->resetRefreshTokenErrors();
        Firebase\FirebaseSession::resetStatusUnavailable();
        Firebase\OwnerSession::resetNoTokenReturned();
    }
}
