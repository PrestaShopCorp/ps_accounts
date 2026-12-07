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

namespace PrestaShop\Module\PsAccounts\ServiceProvider;

use PrestaShop\Module\PsAccounts\Account\Session\Firebase;
use PrestaShop\Module\PsAccounts\Account\Session\ShopSession;
use PrestaShop\Module\PsAccounts\Repository\ConfigurationRepository;
use PrestaShop\Module\PsAccounts\Service\OAuth2\OAuth2Service;
use PrestaShop\Module\PsAccounts\Vendor\PrestaShopCorp\LightweightContainer\ServiceContainer\Contract\IServiceProvider;
use PrestaShop\Module\PsAccounts\Vendor\PrestaShopCorp\LightweightContainer\ServiceContainer\ServiceContainer;

class SessionProvider implements IServiceProvider
{
    /**
     * @param ServiceContainer $container
     *
     * @return void
     */
    public function provide(ServiceContainer $container)
    {
        // Sessions
        $container->registerProvider(ShopSession::class, static function () use ($container) {
            return new ShopSession(
                $container->get(ConfigurationRepository::class),
                $container->get(OAuth2Service::class),
                $container->getParameter('ps_accounts.token_audience'),
                $container->getParameter('ps_accounts.token_expiration_leeway', 60)
            );
        });
        $container->registerProvider(Firebase\OwnerSession::class, static function () use ($container) {
            return new Firebase\OwnerSession(
                $container->get(ConfigurationRepository::class),
                $container->get(ShopSession::class),
                $container->getParameter('ps_accounts.token_expiration_leeway', 60),
                // null: OwnerSession::DEFAULT_EMAIL_VERIFIED_REFRESH_DELAY
                $container->getParameter('ps_accounts.email_verified_refresh_delay', null)
            );
        });
        $container->registerProvider(Firebase\ShopSession::class, static function () use ($container) {
            return new Firebase\ShopSession(
                $container->get(ConfigurationRepository::class),
                $container->get(ShopSession::class),
                $container->getParameter('ps_accounts.token_expiration_leeway', 60)
            );
        });
    }
}
