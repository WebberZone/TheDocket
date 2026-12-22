<?php

namespace Tests\Feature;

use Laravel\Ai\AiManager;
use Tests\TestCase;

/**
 * An update run by an older release leaves a package list without laravel/ai.
 *
 * @since 0.22.0
 */
class AiPackageManifestTest extends TestCase
{
    /**
     * @since 0.22.0
     */
    public function test_the_ai_package_works_when_the_package_list_predates_it(): void
    {
        $packages = require $this->app->getCachedPackagesPath();
        unset($packages['laravel/ai']);
        $path = tempnam(sys_get_temp_dir(), 'packages').'.php';
        file_put_contents($path, '<?php return '.var_export($packages, true).';');
        $_ENV['APP_PACKAGES_CACHE'] = $_SERVER['APP_PACKAGES_CACHE'] = $path;

        try {
            $this->refreshApplication();

            $this->assertSame($path, $this->app->getCachedPackagesPath());
            $this->assertSame($this->app->make(AiManager::class), $this->app->make(AiManager::class));
        } finally {
            unset($_ENV['APP_PACKAGES_CACHE'], $_SERVER['APP_PACKAGES_CACHE']);
            unlink($path);
        }
    }
}
