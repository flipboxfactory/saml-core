<?php

declare(strict_types=1);

namespace flipbox\saml\core\tests;

use CraftCms\Cms\License\LicenseInfoRefresh;
use CraftCms\Cms\Plugin\Plugins;
use CraftCms\Cms\Plugin\Testing\PluginTestCase;
use CraftCms\Cms\User\Models\User;
use flipbox\saml\core\tests\fixtures\plugin\TestPlugin;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Factories\Factory;
use Override;

/**
 * Boots Craft with KeyChain and a fixture SAML plugin (`saml-core-test`, an SP) built on saml-core.
 */
abstract class TestCase extends PluginTestCase
{
    public const PLUGIN_HANDLE = 'saml-core-test';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'CraftCms\\Cms\\Database\\Factories\\'.class_basename($modelName).'Factory',
        );

        $this->plugin()->loadSaml2Container();

        // Installing and loading the plugins queues a license info refresh, which the first request in the test would
        // send to the Craft API when it terminates. Its `Session::save()` re-saves the session after `StartSession`
        // has, ageing the flash data, so the request's validation errors and old input are lost.
        $this->app->make(LicenseInfoRefresh::class)->cancel();
    }

    /**
     * Runs SQLite tests against a database file rather than `:memory:`.
     *
     * Testbench resets the refreshed-database state after every test on an in-memory database, so each test rebuilt it
     * (migrate:fresh plus Craft's install). With a file it's built once and each test runs in a rolled-back transaction.
     */
    #[Override]
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $config = $app->make(Repository::class);
        $connection = 'database.connections.'.$config->get('database.default');

        if ($config->get("$connection.driver") === 'sqlite' && $config->get("$connection.database") === ':memory:') {
            $path = sys_get_temp_dir().'/saml-core-tests-'.md5(__DIR__).'.sqlite';
            touch($path);
            $config->set("$connection.database", $path);
        }
    }

    /**
     * Installs the plugins once, with Craft, instead of in every test (InstallsPlugin's default).
     *
     * Install migrations create tables, and on MySQL DDL implicitly commits the transaction each test runs in.
     * LazilyRefreshDatabase then finds no transaction to roll back and rebuilds the whole database before the next
     * test, which made the MySQL suite several times slower than Postgres or SQLite.
     */
    #[Override]
    protected function migrateDatabases(): void
    {
        parent::migrateDatabases();

        $this->composerInstallPlugin();
        $this->installAndEnablePlugin();
    }

    #[Override]
    public function setupInstallsPlugin(): void
    {
        $this->composerInstallPlugin();

        // Runs the (lazy) migration above on the first test, then starts the test's transaction
        if (! $this->app->get(Plugins::class)->isPluginInstalled(self::PLUGIN_HANDLE)) {
            $this->installAndEnablePlugin();
        }

        $this->app->get(Plugins::class)->loadPlugins();

        $routes = $this->app->get('router')->getRoutes();
        $routes->refreshNameLookups();
        $routes->refreshActionLookups();
    }

    /**
     * saml-core isn't a plugin, so register KeyChain and the fixture plugin instead of the package.
     */
    #[Override]
    public function composerInstallPlugin(): void
    {
        $root = dirname(__DIR__);
        $keychain = json_decode((string) file_get_contents("$root/vendor/flipboxfactory/keychain/composer.json"), true);

        $this->app->when(Plugins::class)
            ->needs('$composerPlugins')
            ->give(fn () => [
                'flipboxfactory/keychain' => [...$keychain['extra'], 'basePath' => "$root/vendor/flipboxfactory/keychain/src"],
                'flipboxfactory/saml-core-test' => [
                    'class' => TestPlugin::class,
                    'handle' => self::PLUGIN_HANDLE,
                    'name' => 'SAML Core Test',
                    'version' => '1.0.0',
                    'schemaVersion' => '1.0.0',
                    'basePath' => __DIR__.'/fixtures/plugin/src',
                ],
            ]);
        $this->app->forgetInstance(Plugins::class);
    }

    #[Override]
    public function installAndEnablePlugin(): void
    {
        $plugins = $this->app->get(Plugins::class);
        $plugins->installPlugin(self::PLUGIN_HANDLE);
        $plugins->enablePlugin(self::PLUGIN_HANDLE);
        $plugins->enablePlugin('keychain');
        $this->app->forgetInstance(Plugins::class);
    }

    protected function plugin(): TestPlugin
    {
        /** @var TestPlugin */
        return TestPlugin::getInstance();
    }

    protected function admin(): User
    {
        return User::query()->where('admin', true)->firstOrFail();
    }
}
