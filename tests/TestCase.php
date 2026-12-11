<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal\Tests;

use Bpmore\FormMarshal\Approvals\ApprovalRepository;
use Bpmore\FormMarshal\ServiceProvider;
use Bpmore\FormMarshal\Settings\SettingsFile;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use Statamic\Addons\Manifest;
use Statamic\Contracts\Forms\Form as FormContract;
use Statamic\Facades\Form;
use Statamic\Facades\Site;
use Statamic\Testing\AddonTestCase;

abstract class TestCase extends AddonTestCase
{
    protected string $addonServiceProvider = ServiceProvider::class;

    private string $sandbox;

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        // AddonTestCase supplies a minimal manifest. The live manifest also carries the editions.
        $metadata = json_decode(file_get_contents(__DIR__ . '/../composer.json'), true, flags: JSON_THROW_ON_ERROR);
        $app->make(Manifest::class)->manifest[$metadata['name']]['editions'] = $metadata['extra']['statamic']['editions'];

        $this->sandbox = sys_get_temp_dir() . '/statamic-form-marshal-' . bin2hex(random_bytes(8));
        $app->useStoragePath($this->sandbox . '/storage');
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        $app['config']->set('statamic.forms.forms', $this->sandbox . '/forms');
        $app['config']->set('statamic.stache.stores.form-submissions.directory', $this->sandbox . '/submissions');
        $app['config']->set('statamic.stache.stores.users.directory', $this->sandbox . '/users');
        $app['config']->set('statamic.users.repositories.file.paths.roles', $this->sandbox . '/roles.yaml');
        $app['config']->set('statamic.system.multisite', true);
        $app['config']->set('statamic.editions.pro', true);
        foreach (['views', 'cache', 'sessions'] as $directory) {
            $app['files']->ensureDirectoryExists(storage_path('framework/' . $directory));
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ApprovalRepository::class, new ApprovalRepository(
            $this->app->make(Filesystem::class),
            $this->sandbox . '/approvals',
        ));

        $this->app->instance(SettingsFile::class, new SettingsFile(
            $this->app->make(Filesystem::class),
            $this->sandbox . '/settings.yaml',
        ));

        Site::setSites([
            'default' => ['name' => 'Main', 'url' => '/', 'locale' => 'en_US'],
            'outreach' => ['name' => 'Outreach', 'url' => '/outreach/', 'locale' => 'en_US'],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->sandbox)) {
            File::deleteDirectory($this->sandbox);
        }

        parent::tearDown();
    }

    protected function form(string $handle, array $fields): FormContract
    {
        $form = Form::make()->handle($handle)->title(ucfirst($handle))
            ->formFields(['sections' => [['fields' => $fields]]]);
        $form->save();

        return $form;
    }
}
