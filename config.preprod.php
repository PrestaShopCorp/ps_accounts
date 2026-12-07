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

return [
    'ps_accounts.segment_write_key' => 'eYODaH20rT1lMRTTUtAa15BKBlV1XUXQ',
    'ps_accounts.accounts_api_url' => 'https://accounts-api.preproduction.prestashop.com/',
    'ps_accounts.accounts_ui_url' => 'https://accounts.preproduction.prestashop.com',
    'ps_accounts.billing_api_url' => 'https://billing-api.distribution-preprod.prestashop.net/',
    'ps_accounts.sso_api_url' => 'https://auth.preproduction.prestashop.com/api/v1/',
    'ps_accounts.sso_account_url' => 'https://authv2.preproduction.prestashop.com/login',
    'ps_accounts.indirect_channel_api_url' => 'https://indirect-channel-api-preprod.prestashop.net',
    'ps_accounts.segment_api_key' => 'yO1sKx3Xe9upW4bRDoRXEB0TZEXQm2y3',
    'ps_accounts.sso_resend_verification_email_url' => 'https://auth-preprod.prestashop.com/account/send-verification-email',
    'ps_accounts.sentry_credentials' => 'https://a065bd1f092f8c849e6076fe0640d049@o298402.ingest.us.sentry.io/5354585',
    'ps_accounts.accounts_vue_cdn_url' => 'https://unpkg.com/prestashop_accounts_vue_components/dist/psaccountsVue.js',
    'ps_accounts.accounts_cdn_url' => 'https://preproduction-assets.prestashop3.com/accounts-components/1/psaccountsVue.js',
    'ps_accounts.cors_allowed_origins' => [
        'https://integration-assets.prestashop3.com',
        'https://preproduction-assets.prestashop3.com',
        'https://assets.prestashop3.com',
    ],

    'ps_accounts.environment' => 'preprod',

    // whether to check ssl certificate when calling external api
    'ps_accounts.check_api_ssl_cert' => true,
    // whether to verify tokens while storing link account
    'ps_accounts.verify_account_tokens' => true,

    // a page to display "Update Your Module" message
    'ps_accounts.svc_accounts_ui_url' => 'https://accounts.psessentials-integration.net',

    'ps_accounts.oauth2_url' => 'https://oauth.preproduction.prestashop.com',
    'ps_accounts.token_audience' => 'https://accounts-api.distribution-preprod.prestashop.net',
    'ps_accounts.token_validator_leeway' => 900,
    'ps_accounts.token_expiration_leeway' => 60,
    // minimum delay in seconds between two user token refreshes forced to read an unverified email again (ACC-3755)
    'ps_accounts.email_verified_refresh_delay' => 300,

    'ps_accounts.testimonials_url' => 'https://assets.prestashop3.com/dst/accounts/assets/testimonials.json',

    'ps_accounts.log_level' => 'INFO',
];
