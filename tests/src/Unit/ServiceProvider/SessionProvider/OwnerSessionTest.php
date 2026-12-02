<?php

namespace PrestaShop\Module\PsAccounts\Tests\Unit\ServiceProvider\SessionProvider;

use PrestaShop\Module\PsAccounts\Account\Session\Firebase\OwnerSession;
use PrestaShop\Module\PsAccounts\ServiceContainer\PsAccountsContainer;
use PrestaShop\Module\PsAccounts\Tests\TestCase;

/**
 * ACC-3755: the email verification refresh delay is read from the container parameter.
 */
class OwnerSessionTest extends TestCase
{
    /**
     * @var string|null
     */
    private $configFile;

    public function tear_down()
    {
        if (null !== $this->configFile && file_exists($this->configFile)) {
            unlink($this->configFile);
        }

        parent::tear_down();
    }

    /**
     * @test
     */
    public function itShouldShipEmailVerifiedRefreshDelayParameter()
    {
        // the shipped configuration files, not the installed config.php: a platform may provide
        // its own (the PrestaShop 9 image copies its bundled module's config.php when it is missing)
        foreach (['dist', 'prod', 'preprod', 'local', 'bulle'] as $env) {
            $config = require $this->module->getLocalPath() . 'config.' . $env . '.php';

            $this->assertArrayHasKey('ps_accounts.email_verified_refresh_delay', $config, 'config.' . $env . '.php');
            $this->assertSame(
                OwnerSession::DEFAULT_EMAIL_VERIFIED_REFRESH_DELAY,
                $config['ps_accounts.email_verified_refresh_delay'],
                'config.' . $env . '.php'
            );
        }
    }

    /**
     * @test
     */
    public function itShouldThrottleWithDelayFromContainerParameter()
    {
        $session = $this->getOwnerSessionFromContainer(['ps_accounts.email_verified_refresh_delay' => 42]);

        // margins around 42 s: time() may tick between this line and the session's own time()
        $this->configurationRepository->updateEmailVerifiedRefreshedAt(time() - 32);
        $this->assertFalse($this->isEmailVerifiedRefreshDue($session));

        $this->configurationRepository->updateEmailVerifiedRefreshedAt(time() - 52);
        $this->assertTrue($this->isEmailVerifiedRefreshDue($session));
    }

    /**
     * @test
     */
    public function itShouldDefaultToFiveMinutesWithoutContainerParameter()
    {
        $session = $this->getOwnerSessionFromContainer([], ['ps_accounts.email_verified_refresh_delay']);

        $this->configurationRepository->updateEmailVerifiedRefreshedAt(time() - 290);
        $this->assertFalse($this->isEmailVerifiedRefreshDue($session));

        $this->configurationRepository->updateEmailVerifiedRefreshedAt(time() - 310);
        $this->assertTrue($this->isEmailVerifiedRefreshDue($session));
    }

    /**
     * Resolve OwnerSession through the providers of a new module container, whose configuration
     * is the module one with some parameters overridden or removed.
     *
     * @param array $parameters
     * @param string[] $removedParameters
     *
     * @return OwnerSession
     */
    private function getOwnerSessionFromContainer(array $parameters, array $removedParameters = [])
    {
        $config = require $this->module->getLocalPath() . 'config.php';
        foreach ($removedParameters as $name) {
            unset($config[$name]);
        }
        $config = array_merge($config, $parameters);

        $this->configFile = tempnam(sys_get_temp_dir(), 'ps_accounts_config_');
        file_put_contents($this->configFile, '<?php return ' . var_export($config, true) . ';');

        $container = (new PsAccountsContainer($this->configFile))->init();

        return $container->get(OwnerSession::class);
    }

    /**
     * @param OwnerSession $session
     *
     * @return bool
     */
    private function isEmailVerifiedRefreshDue(OwnerSession $session)
    {
        $method = new \ReflectionMethod($session, 'isEmailVerifiedRefreshDue');
        $method->setAccessible(true);

        return $method->invoke($session);
    }
}
