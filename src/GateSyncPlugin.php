<?php

namespace ZiadAbdelati\GateSync;

use App\Contracts\Plugins\HasPluginSettings;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Panel;
use Illuminate\Support\Facades\Artisan;
use Throwable;
use ZiadAbdelati\GateSync\Services\GateSyncService;
use ZiadAbdelati\GateSync\Support\EggTagMatcher;

class GateSyncPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    public function getId(): string
    {
        return 'gate-sync';
    }

    public function register(Panel $panel): void
    {
        $id = str($panel->getId())->title();

        $panel->discoverResources(plugin_path($this->getId(), "src/Filament/$id/Resources"), "ZiadAbdelati\\GateSync\\Filament\\$id\\Resources");
        $panel->discoverPages(plugin_path($this->getId(), "src/Filament/$id/Pages"), "ZiadAbdelati\\GateSync\\Filament\\$id\\Pages");
    }

    public function boot(Panel $panel): void {}

    /**
     * Prefills the settings form with the values currently in use. Required by
     * HasPluginSettings as of Panel v1.0.0-beta36 (pelican-dev/panel#2453).
     *
     * @return array<string, mixed>
     */
    public function getSettingsFormData(): array
    {
        return [
            'domain_suffix' => config('gate-sync.domain_suffix'),
            'config_path' => config('gate-sync.config_path'),
            'allowed_egg_tags' => EggTagMatcher::parseAllowedTags(config('gate-sync.allowed_egg_tags')),
        ];
    }

    public function getSettingsForm(): array
    {
        return [
            TextInput::make('domain_suffix')
                ->label(trans('gate-sync::strings.domain_suffix'))
                ->helperText(trans('gate-sync::strings.domain_suffix_help'))
                ->placeholder('.mc.example.com')
                ->required()
                ->regex('/^\.?[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i')
                ->default(fn () => config('gate-sync.domain_suffix')),
            TextInput::make('config_path')
                ->label(trans('gate-sync::strings.config_path'))
                ->helperText(trans('gate-sync::strings.config_path_help'))
                ->placeholder('/data/config.yml')
                ->required()
                ->default(fn () => config('gate-sync.config_path')),
            TagsInput::make('allowed_egg_tags')
                ->label(trans('gate-sync::strings.allowed_egg_tags'))
                ->helperText(trans('gate-sync::strings.allowed_egg_tags_help'))
                ->placeholder(trans('gate-sync::strings.allowed_egg_tags_placeholder'))
                ->splitKeys(['Tab', ','])
                ->nestedRecursiveRules([
                    'string',
                    'max:64',
                    'regex:/^[^"\'\\\\\x00-\x1F\x7F]+$/',
                    'not_regex:/\$\{/',
                ])
                ->default(fn () => EggTagMatcher::parseAllowedTags(config('gate-sync.allowed_egg_tags'))),
        ];
    }

    public function saveSettings(array $data): void
    {
        $suffix = ltrim(trim((string) $data['domain_suffix']), '.');
        $suffix = $suffix !== '' ? '.' . $suffix : '';
        $configPath = trim((string) $data['config_path']);
        $allowedEggTags = EggTagMatcher::serializeTags($data['allowed_egg_tags'] ?? []);

        $this->writeToEnvironment([
            'GATESYNC_DOMAIN_SUFFIX' => $suffix,
            'GATESYNC_CONFIG_PATH' => $configPath,
            'GATESYNC_ALLOWED_EGG_TAGS' => $allowedEggTags,
        ]);

        // Drop any cached config (bootstrap/cache/config.php) so that LATER
        // requests — e.g. the model-event syncs fired when a subdomain is added
        // or edited in the client panel — read the new values from .env instead
        // of a stale cache. Without this, only this request (which gets the
        // runtime override below) would use the correct path.
        try {
            Artisan::call('config:clear');
        } catch (Throwable $e) {
            report($e);
        }

        // Apply at runtime so the immediate resync below uses the new values
        // (the .env write is not reflected in this request's config otherwise).
        config([
            'gate-sync.domain_suffix' => $suffix,
            'gate-sync.config_path' => $configPath,
            'gate-sync.allowed_egg_tags' => $allowedEggTags,
        ]);

        try {
            $summary = app(GateSyncService::class)->syncAll();
        } catch (Throwable $e) {
            Notification::make()
                ->title(trans('gate-sync::strings.notifications.write_failed'))
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        Notification::make()
            ->title(trans('gate-sync::strings.notifications.settings_saved'))
            ->body(trans('gate-sync::strings.notifications.synced_body', [
                'routes' => $summary['routes'],
                'path' => $summary['path'],
            ]))
            ->success()
            ->send();
    }
}
