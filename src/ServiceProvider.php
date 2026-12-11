<?php

declare(strict_types=1);

namespace Bpmore\FormMarshal;

use Bpmore\FormMarshal\Approvals\ApprovalRepository;
use Bpmore\FormMarshal\Cleanup\CleanupAccess;
use Bpmore\FormMarshal\Cleanup\CleanupStore;
use Bpmore\FormMarshal\Commands\Expire;
use Bpmore\FormMarshal\Commands\Purge;
use Bpmore\FormMarshal\Commands\Scan;
use Bpmore\FormMarshal\Enforcement\Edition;
use Bpmore\FormMarshal\Incidents\IncidentLog;
use Bpmore\FormMarshal\Listeners\AttachFormGuards;
use Bpmore\FormMarshal\Listeners\EnforceSubmission;
use Bpmore\FormMarshal\Listeners\RefreshFormVerdicts;
use Bpmore\FormMarshal\Settings\AlertSettings;
use Bpmore\FormMarshal\Settings\SettingsFile;
use Bpmore\FormMarshal\Tags\FormMarshal;
use Bpmore\FormMarshalCore\Rules\RulePack;
use Bpmore\FormMarshalCore\Rules\RulePackLoader;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Statamic\Contracts\Forms\Form;
use Statamic\Events\FormSaved;
use Statamic\Events\FormSubmitted;
use Statamic\Events\SubmissionSaving;
use Statamic\Facades\CP\Nav;
use Statamic\Facades\Permission;
use Statamic\Providers\AddonServiceProvider;

final class ServiceProvider extends AddonServiceProvider
{
    protected $routes = ['cp' => __DIR__ . '/../routes/cp.php'];

    protected $commands = [Scan::class, Expire::class, Purge::class];

    protected $tags = [FormMarshal::class];

    protected $listen = [
        RouteMatched::class => [AttachFormGuards::class],
        FormSaved::class => [RefreshFormVerdicts::class],
        FormSubmitted::class => [EnforceSubmission::class],
        SubmissionSaving::class => [EnforceSubmission::class],
    ];

    protected $vite = [
        'input' => ['resources/js/cp.js'],
        'publicDirectory' => 'resources/dist',
    ];

    public function register(): void
    {
        parent::register();

        $this->app->scoped(RulePack::class, fn () => RulePackLoader::load(
            $this->app->make(Edition::class)->canScanValues() ? config('form-marshal.rule_packs', ['default']) : ['default'],
        ));
        $this->app->bind(ApprovalRepository::class, fn ($app) => new ApprovalRepository(
            $app->make(Filesystem::class),
            base_path('content/form-marshal'),
        ));
        $this->app->bind(SettingsFile::class, fn ($app) => new SettingsFile(
            $app->make(Filesystem::class),
            base_path('content/form-marshal/settings.yaml'),
        ));
    }

    protected function schedule($schedule): void
    {
        $schedule->call(function (): void {
            if (app(Edition::class)->canScanValues()) {
                app(IncidentLog::class)->prune();
            }
            app(CleanupStore::class)->prune();
        })->daily();
        $schedule->command('form-marshal:purge')->daily()->withoutOverlapping();
        $schedule->command('form-marshal:expire')->everyMinute()->withoutOverlapping();
    }

    public function bootAddon(): void
    {
        Permission::register(CleanupAccess::PERMISSION)->label(__('form-marshal::messages.cleanup_permission'));
        Permission::register('view form marshal report')->label(__('form-marshal::messages.view_permission'));
        Permission::register('manage form marshal settings')->label(__('form-marshal::messages.manage_permission'));
        Permission::register('acknowledge form marshal warnings')->label(__('form-marshal::messages.ack_permission'));
        Permission::register('approve form marshal exceptions')->label(__('form-marshal::messages.approve_permission'));

        Nav::extend(function ($nav): void {
            if (Route::has('statamic.cp.form-marshal.report') && Gate::allows('view form marshal report')) {
                $nav->tools(__('form-marshal::messages.title'))->route('form-marshal.report')->icon('forms');
            }
        });

        Inertia::share('formMarshalEditor', function (): ?array {
            $request = request();
            if (!$request instanceof Request || !$request->routeIs('statamic.cp.*') || !$request->user()) {
                return null;
            }

            $form = $request->route('form');
            $canViewForm = $form instanceof Form && Gate::allows('view', $form);
            $url = $canViewForm && $request->routeIs('statamic.cp.forms.edit', 'statamic.cp.forms.builder.edit')
                ? cp_route('form-marshal.panel', $form->handle())
                : null;

            $alert = $canViewForm || Gate::allows('index', Form::class) ? app(AlertSettings::class)->text() : null;
            if (!$url && !$alert) {
                return null;
            }

            return ['url' => $url, 'alert' => $alert, 'copy' => __('form-marshal::messages')];
        });
    }
}
