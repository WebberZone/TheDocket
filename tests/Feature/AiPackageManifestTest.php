<?php

namespace Tests\Feature;

use Laravel\Ai\AiManager;
use Laravel\Passkeys\Contracts\PasskeyRegistrationResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * An update run by an older release leaves a package list without newer packages.
 *
 * @since 0.22.0
 */
class AiPackageManifestTest extends TestCase
{
    /**
     * @return array<string, array{string, class-string}>
     */
    public static function packages(): array
    {
        return ['AI' => ['laravel/ai', AiManager::class], 'passkeys' => ['laravel/passkeys', PasskeyRegistrationResponse::class]];
    }

    /**
     * @since 0.22.0
     *
     * @param  class-string  $service
     */
    #[DataProvider('packages')]
    public function test_a_package_works_when_the_package_list_predates_it(string $package, string $service): void
    {
        $packages = require $this->app->getCachedPackagesPath();
        unset($packages[$package]);
        $path = tempnam(sys_get_temp_dir(), 'packages').'.php';
        file_put_contents($path, '<?php return '.var_export($packages, true).';');
        $_ENV['APP_PACKAGES_CACHE'] = $_SERVER['APP_PACKAGES_CACHE'] = $path;

        try {
            $this->refreshApplication();

            $this->assertSame($path, $this->app->getCachedPackagesPath());
            $this->assertSame($this->app->make($service), $this->app->make($service));
        } finally {
            unset($_ENV['APP_PACKAGES_CACHE'], $_SERVER['APP_PACKAGES_CACHE']);
            unlink($path);
        }
    }
}
