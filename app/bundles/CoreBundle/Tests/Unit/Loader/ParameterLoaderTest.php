<?php

declare(strict_types=1);

namespace Mautic\CoreBundle\Tests\Unit\Loader;

use Mautic\CoreBundle\Loader\ParameterLoader;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

final class ParameterLoaderTest extends TestCase
{
    /**
     * @var array<string, mixed>
     */
    protected static array $backupDotEnv;

    /**
     * @var array<string, mixed>
     */
    protected static array $backupSysEnv;

    /**
     * @var array<int, string>
     */
    protected static array $backupEnvVars;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$backupEnvVars = [
            'MAUTIC_CONFIG_PARAMETERS',
            'MAUTIC_TRANSLATIONS_FETCH_URL',
            'MAUTIC_ALLOWED_EXTENSIONS',
        ];
        self::$backupSysEnv = array_intersect_key(getenv(), array_flip(self::$backupEnvVars));
        self::$backupDotEnv = array_intersect_key($_ENV, array_flip(self::$backupEnvVars));
    }

    public static function tearDownAfterClass(): void
    {
        array_walk(self::$backupSysEnv, function ($value, $key) { putenv("{$key}={$value}"); });
        array_walk(self::$backupDotEnv, function ($value, $key) { $_ENV[$key] = $value; });

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::$backupEnvVars as $key) {
            putenv("{$key}=");
            unset($_ENV[$key]);
        }
    }

    public function testDefaultParametersAreLoaded(): void
    {
        $loader = new ParameterLoader(__DIR__.'/TestRoot/app');
        $this->assertEquals('smtp://localhost:25', $loader->getDefaultParameters()['mailer_dsn']);
        $this->assertEquals('https://language-packs.mautic.com/', $loader->getDefaultParameters()['translations_fetch_url']);
        $this->assertIsArray($loader->getDefaultParameters()['allowed_extensions']);
    }

    public function testParametersAreLoadedFromLocalConfig(): void
    {
        $loader = new ParameterLoader(__DIR__.'/TestRoot/app');
        $this->assertEquals('foobar.com', $loader->getParameterBag()->get('mailer_dsn'));
        $this->assertEquals('', $loader->getParameterBag()->get('translations_fetch_url'));
        $this->assertEquals('', $loader->getParameterBag()->get('allowed_extensions'));
    }

    public function testParametersAreLoadedFromDotEnvFile(): void
    {
        $dotEnv = new Dotenv();
        $dotEnv->loadEnv(__DIR__.'/TestRoot/.env');

        $loader = new ParameterLoader(__DIR__.'/TestRoot/app');
        $this->assertEquals('bar.com', $loader->getParameterBag()->get('mailer_dsn'));
        $this->assertEquals('https://language-packs.bar.com/', $loader->getParameterBag()->get('translations_fetch_url'));
        $this->assertEquals(['png'], $loader->getParameterBag()->get('allowed_extensions'));
    }

    public function testParametersAreLoadedFromSystemEnvironment(): void
    {
        $envParameters = json_encode(['mailer_dsn' => 'foo.com']);
        putenv('MAUTIC_CONFIG_PARAMETERS='.$envParameters);
        putenv('MAUTIC_TRANSLATIONS_FETCH_URL=https://language-packs.foo.com/');
        putenv('MAUTIC_ALLOWED_EXTENSIONS=["jpg"]');

        $loader = new ParameterLoader(__DIR__.'/TestRoot/app');
        $this->assertEquals('foo.com', $loader->getParameterBag()->get('mailer_dsn'));
        $this->assertEquals('https://language-packs.foo.com/', $loader->getParameterBag()->get('translations_fetch_url'));
        $this->assertEquals(['jpg'], $loader->getParameterBag()->get('allowed_extensions'));
    }

    public function testGetWebrootDirReturnsProjectRootWhenNoWebRootConfigured(): void
    {
        $tempDir = sys_get_temp_dir().'/mautic_test_'.uniqid();
        mkdir($tempDir);

        // Create a composer.json without web-root configuration
        file_put_contents($tempDir.'/composer.json', json_encode([
            'name' => 'test/project',
            'extra' => [
                'public-dir' => '.',
            ],
        ]));

        $result = ParameterLoader::getWebrootDir($tempDir);

        $this->assertSame($tempDir, $result);

        // Cleanup
        unlink($tempDir.'/composer.json');
        rmdir($tempDir);
    }

    public function testGetWebrootDirDetectsMauticScaffoldWebRoot(): void
    {
        $tempDir = sys_get_temp_dir().'/mautic_test_'.uniqid();
        mkdir($tempDir);
        mkdir($tempDir.'/docroot');

        // Create a composer.json with mautic-scaffold web-root (recommended-project style)
        file_put_contents($tempDir.'/composer.json', json_encode([
            'name' => 'mautic/recommended-project',
            'extra' => [
                'mautic-scaffold' => [
                    'locations' => [
                        'web-root' => 'docroot/',
                    ],
                ],
            ],
        ]));

        $result = ParameterLoader::getWebrootDir($tempDir);

        $this->assertSame($tempDir.'/docroot', $result);

        // Cleanup
        unlink($tempDir.'/composer.json');
        rmdir($tempDir.'/docroot');
        rmdir($tempDir);
    }

    public function testGetWebrootDirDetectsSymfonyPublicDir(): void
    {
        $tempDir = sys_get_temp_dir().'/mautic_test_'.uniqid();
        mkdir($tempDir);
        mkdir($tempDir.'/public');

        // Create a composer.json with Symfony's public-dir
        file_put_contents($tempDir.'/composer.json', json_encode([
            'name' => 'test/project',
            'extra' => [
                'public-dir' => 'public',
            ],
        ]));

        $result = ParameterLoader::getWebrootDir($tempDir);

        $this->assertSame($tempDir.'/public', $result);

        // Cleanup
        unlink($tempDir.'/composer.json');
        rmdir($tempDir.'/public');
        rmdir($tempDir);
    }

    public function testGetWebrootDirFallsBackToProjectRootWhenDirectoryDoesNotExist(): void
    {
        $tempDir = sys_get_temp_dir().'/mautic_test_'.uniqid();
        mkdir($tempDir);

        // Create a composer.json pointing to a non-existent directory
        file_put_contents($tempDir.'/composer.json', json_encode([
            'name' => 'test/project',
            'extra' => [
                'mautic-scaffold' => [
                    'locations' => [
                        'web-root' => 'nonexistent/',
                    ],
                ],
            ],
        ]));

        $result = ParameterLoader::getWebrootDir($tempDir);

        $this->assertSame($tempDir, $result);

        // Cleanup
        unlink($tempDir.'/composer.json');
        rmdir($tempDir);
    }

    /**
     * A value already present because a real .env/.env.local file set it earlier during the
     * application's bootstrap must win over the value computed from local.php. Symfony tracks
     * such values in $_ENV['SYMFONY_DOTENV_VARS'] so that later .env layers (.env.local,
     * .env.$env, ...) may still override them - and Dotenv::populate() only protects values that
     * are *not* tracked there. That is exactly how this bug slipped through: our own later
     * populate() call was indistinguishable from just another legitimate .env cascade layer, so
     * it was allowed to silently overwrite a real .env file's value, even though a plain system
     * environment variable of the same name (never tracked in SYMFONY_DOTENV_VARS) would not be.
     *
     * Run in an isolated process: the fix only protects the first time ParameterLoader populates
     * a given key in a process (see ParameterLoader::$selfPopulatedEnvKeys), so this needs a
     * process where MAUTIC_MAILER_DSN has not already been touched by another test's loader call.
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testLoadIntoEnvironmentDoesNotOverrideAnExistingEnvValue(): void
    {
        // The TestRoot fixture's local.php sets 'mailer_dsn' => 'foobar.com', which is mapped to
        // the MAUTIC_MAILER_DSN environment variable.
        $_ENV['MAUTIC_MAILER_DSN']   = 'from-dotenv-file';
        $_ENV['SYMFONY_DOTENV_VARS'] = 'MAUTIC_MAILER_DSN';

        $loader = new ParameterLoader(__DIR__.'/TestRoot/app');
        $loader->loadIntoEnvironment();

        $this->assertEquals('from-dotenv-file', $_ENV['MAUTIC_MAILER_DSN']);
    }
}
