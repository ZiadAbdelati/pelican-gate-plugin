<?php

namespace ZiadAbdelati\GateSync;

use App\Contracts\Plugins\HasPluginSettings;
use App\Traits\EnvironmentWriterTrait;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Panel;
use Throwable;
use ZiadAbdelati\GateSync\Services\GateSyncService;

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

    public function getSettingsForm(): array
    {
        return [
            TextInput::make('domain_suffix')
                ->label(trans('gate-sync::strings.domain_suffix'))
                ->helperText(trans('gate-sync::strings.domain_suffix_help'))
                ->placeholder('.mc.example.com')
                ->required()
                ->default(fn () => config('gatesync.domain_suffix')),
            TextInput::make('config_path')
                ->label(trans('gate-sync::strings.config_path'))
                ->helperText(trans('gate-sync::strings.config_path_help'))
                ->placeholder('/data/config.yml')
                ->required()
                ->default(fn () => config('gatesync.config_path')),
        ];
    }

    public function saveSettings(array $data): void
    {
        $this->writeToEnvironment([
            'GATESYNC_DOMAIN_SUFFIX' => $data['domain_suffix'],
            'GATESYNC_CONFIG_PATH' => $data['config_path'],
        ]);

        // Apply at runtime so the immediate resync below uses the new values
        // (the .env write is not reflected in cached config until next boot).
        config([
            'gatesync.domain_suffix' => $data['domain_suffix'],
            'gatesync.config_path' => $data['config_path'],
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
