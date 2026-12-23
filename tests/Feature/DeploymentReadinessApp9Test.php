<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * التطبيق العملي 9: جاهزية النشر على Render.
 * نتحقق من ملفات النشر نفسها (Dockerfile/render.yaml/build.sh)
 * ومن قواعد الأمان: لا أسرار في الملفات، و.env خارج Git والصورة.
 */
class DeploymentReadinessApp9Test extends TestCase
{
    private function file(string $path): string
    {
        $full = base_path($path);
        $this->assertFileExists($full, "ملف النشر مفقود: {$path}");

        return (string) file_get_contents($full);
    }

    public function test_dockerfile_builds_production_image_without_secrets(): void
    {
        $dockerfile = $this->file('Dockerfile');

        // مراحل البناء الثلاث وامتدادات الإنتاج الضرورية.
        foreach (['node:22', 'composer:2', 'php:8.3-apache',
            'pdo_pgsql', 'pdo_mysql', 'gd', 'zip', 'npm run build',
            '--no-dev', 'APACHE_DOCUMENT_ROOT=/var/www/html/public'] as $needle) {
            $this->assertStringContainsString($needle, $dockerfile);
        }

        // لا مفاتيح ولا كلمات مرور مكتوبة في الصورة.
        $this->assertStringNotContainsString('base64:', $dockerfile);
        $this->assertDoesNotMatchRegularExpression('/APP_KEY\s*=/', $dockerfile);
    }

    public function test_entrypoint_migrates_links_storage_and_caches(): void
    {
        $entrypoint = $this->file('docker/entrypoint.sh');

        foreach (['storage:link', 'migrate --force', 'config:cache',
            'route:cache', 'view:cache', 'PORT'] as $needle) {
            $this->assertStringContainsString($needle, $entrypoint);
        }
        $this->assertTrue(is_executable(base_path('docker/entrypoint.sh')));
    }

    public function test_build_script_automates_full_build(): void
    {
        $build = $this->file('build.sh');

        foreach (['composer install --optimize-autoloader --no-dev',
            'npm run build', 'storage:link', 'migrate --force',
            'artisan optimize'] as $needle) {
            $this->assertStringContainsString($needle, $build);
        }
        $this->assertTrue(is_executable(base_path('build.sh')));
    }

    public function test_render_blueprint_wires_cloud_database_via_env(): void
    {
        $render = $this->file('render.yaml');

        foreach (['runtime: docker', 'healthCheckPath: /up',
            'APP_ENV', 'production', 'APP_DEBUG', 'DB_CONNECTION',
            'pgsql', 'fromDatabase', 'kodi-db'] as $needle) {
            $this->assertStringContainsString($needle, $render);
        }

        // APP_KEY يدوي من اللوحة (sync: false) لا قيمة مكتوبة.
        $this->assertMatchesRegularExpression(
            '/key: APP_KEY\s*\n\s*sync: false/', $render);
        $this->assertStringNotContainsString('base64:', $render);
    }

    public function test_env_and_vendor_never_reach_git_or_image(): void
    {
        $gitignore = $this->file('.gitignore');
        foreach (['.env', '/vendor', '/node_modules'] as $needle) {
            $this->assertStringContainsString($needle, $gitignore);
        }

        $dockerignore = $this->file('.dockerignore');
        foreach (['.env', 'vendor', 'node_modules'] as $needle) {
            $this->assertStringContainsString($needle, $dockerignore);
        }
    }

    public function test_health_endpoint_answers_for_render(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_deployment_guide_documents_steps_and_limits(): void
    {
        $guide = $this->file('DEPLOYMENT.md');

        foreach (['GitHub', 'APP_KEY', 'Blueprint', 'APP_DEBUG=false',
            'Custom Domain', 'SEED_ON_DEPLOY'] as $needle) {
            $this->assertStringContainsString($needle, $guide);
        }
    }
}
