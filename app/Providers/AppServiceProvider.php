<?php

declare(strict_types=1);

namespace App\Providers;

use App\Adapters\AegisAdapter;
use App\Adapters\AnthropicVisionAdapter;
use App\Adapters\FleetAccountingAdapter;
use App\Adapters\FleetAccountingRegisterAdapter;
use App\Adapters\FleetPushAdapter;
use App\Adapters\PulseAdapter;
use App\Adapters\R2StorageAdapter;
use App\Adapters\ZekiniMailAdapter;
use App\Adapters\ZekiniWhatsAppAdapter;
use App\Contracts\Adapters\AccountingAdapterInterface;
use App\Contracts\Adapters\AiInputCheckInterface;
use App\Contracts\Adapters\AiVisionAdapterInterface;
use App\Contracts\Adapters\MailAdapterInterface;
use App\Contracts\Adapters\PropertyRegisterAdapterInterface;
use App\Contracts\Adapters\PulseAdapterInterface;
use App\Contracts\Adapters\PushAdapterInterface;
use App\Contracts\Adapters\StorageAdapterInterface;
use App\Contracts\Adapters\WhatsAppAdapterInterface;
use App\Factories\AreaRoomWriteFactory;
use App\Factories\EvidenceWriteFactory;
use App\Factories\InspectionWriteFactory;
use App\Factories\LeaseWriteFactory;
use App\Factories\OrganisationWriteFactory;
use App\Factories\PropertyWriteFactory;
use App\Factories\UserWriteFactory;
use App\Mail\FleetMailTransport;
use App\Mail\LabelOutgoingMail;
use App\Models\User;
use App\Repositories\AreaRoomRepository;
use App\Repositories\AuditLogRepository;
use App\Repositories\EvidenceRepository;
use App\Repositories\InspectionRepository;
use App\Repositories\LeaseRepository;
use App\Repositories\OrganisationRepository;
use App\Repositories\PropertyRepository;
use App\Repositories\UserRepository;
use App\Services\Auth\GoogleSignedInResponder;
use App\Services\Auth\UserGoogleAccountStore;
use App\Services\Auth\UserSsoAccountStore;
use App\Services\AuthEventSubscriber;
use App\Services\InspectionTemplateService;
use App\Support\EnvironmentStamp;
use App\Support\Tenancy\CurrentOrganisation;
use App\Support\Wallboard\WallboardMeasures;
use App\Support\Wallboard\WallboardPush;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Facades\Socialite;
use Psr\Http\Message\RequestInterface;
use Zekini\GoogleSignIn\Contracts\GoogleAccountStore;
use Zekini\GoogleSignIn\Contracts\SignedInResponder;
use Zekini\GoogleSignIn\Contracts\SsoAccountStore;
use Zekini\GoogleSignIn\Contracts\TracksSsoLinks;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentOrganisation::class);

        $this->app->bind(StorageAdapterInterface::class, R2StorageAdapter::class);
        $this->app->bind(AccountingAdapterInterface::class, FleetAccountingAdapter::class);
        $this->app->bind(WhatsAppAdapterInterface::class, ZekiniWhatsAppAdapter::class);
        $this->app->bind(MailAdapterInterface::class, ZekiniMailAdapter::class);
        $this->app->bind(PulseAdapterInterface::class, PulseAdapter::class);
        $this->app->bind(PushAdapterInterface::class, FleetPushAdapter::class);
        $this->app->bind(AiVisionAdapterInterface::class, AnthropicVisionAdapter::class);
        $this->app->bind(AiInputCheckInterface::class, AegisAdapter::class);
        $this->app->bind(PropertyRegisterAdapterInterface::class, FleetAccountingRegisterAdapter::class);

        $this->app->bind(GoogleAccountStore::class, UserGoogleAccountStore::class);
        $this->app->bind(SsoAccountStore::class, UserSsoAccountStore::class);
        $this->app->bind(TracksSsoLinks::class, UserSsoAccountStore::class);
        $this->app->bind(SignedInResponder::class, GoogleSignedInResponder::class);

        // On the mail manager's own resolution, not in boot(): an early resolution of the default mailer
        // would otherwise fail with "Unsupported mail transport [fleet_mail]".
        $this->callAfterResolving('mail.manager', static function (MailManager $manager, Application $app): void {
            $manager->extend(
                'fleet_mail',
                static fn(): FleetMailTransport => new FleetMailTransport($app->make(MailAdapterInterface::class)),
            );
        });

        $this->app->singleton(OrganisationRepository::class);
        $this->app->singleton(PropertyRepository::class);
        $this->app->singleton(\App\Repositories\SiteRepository::class);
        $this->app->singleton(\App\Factories\SiteWriteFactory::class);
        $this->app->singleton(AreaRoomRepository::class);
        $this->app->singleton(EvidenceRepository::class);
        $this->app->singleton(LeaseRepository::class);
        $this->app->singleton(AuditLogRepository::class);
        $this->app->singleton(UserRepository::class);
        $this->app->singleton(InspectionRepository::class);
        $this->app->singleton(InspectionTemplateService::class);

        $this->app->singleton(OrganisationWriteFactory::class);
        $this->app->singleton(PropertyWriteFactory::class);
        $this->app->singleton(AreaRoomWriteFactory::class);
        $this->app->singleton(EvidenceWriteFactory::class);
        $this->app->singleton(LeaseWriteFactory::class);
        $this->app->singleton(UserWriteFactory::class);
        $this->app->singleton(InspectionWriteFactory::class);

        // One instance, so several saves in one transaction become one push per measure.
        $this->app->singleton(WallboardPush::class);
    }

    public function boot(): void
    {
        // Outside production an N+1 throws; in production a missed eager load still renders.
        Model::preventLazyLoading(!app()->isProduction());

        // Read from config, not env(): .env is not loaded once the config is cached.
        EncryptCookies::except([(string) config('auth-package.trusted_devices.cookie')]);

        Event::subscribe(AuthEventSubscriber::class);
        Event::listen(MessageSending::class, LabelOutgoingMail::class);

        // Who may edit the list of people a non-production copy can send to. The list is the whole instance's, and
        // anybody can sign up and be an organisation's admin, so it is named people and not a role.
        Gate::define(
            'manage-outbound-testers',
            static fn(User $user): bool => $user->hasVerifiedEmail()
            && in_array(strtolower($user->email), config()->array('services.outbound_testers.managers'), true),
        );

        // Outside production every call this app makes names its environment; on production it adds nothing.
        Http::globalRequestMiddleware(static function (RequestInterface $request): RequestInterface {
            foreach (EnvironmentStamp::headers() as $name => $value) {
                $request = $request->withHeader($name, $value);
            }

            return $request;
        });

        // A dashboard figure moves when a record behind it is saved or deleted: push it, never poll for it.
        foreach (array_keys(WallboardMeasures::MOVED_BY) as $model) {
            $push = static fn(Model $record) => app(WallboardPush::class)->moved($record);
            $model::saved($push);
            $model::deleted($push);
        }

        Socialite::extend('google', static function (): \Laravel\Socialite\Contracts\Provider {
            $config = config('services.google', []);

            return Socialite::buildProvider(\Laravel\Socialite\Two\GoogleProvider::class, $config);
        });
    }
}
