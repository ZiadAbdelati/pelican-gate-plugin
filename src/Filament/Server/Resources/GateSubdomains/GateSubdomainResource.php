<?php

namespace ZiadAbdelati\GateSync\Filament\Server\Resources\GateSubdomains;

use App\Models\Server;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use ZiadAbdelati\GateSync\Filament\Server\Resources\GateSubdomains\Pages\ListGateSubdomains;
use ZiadAbdelati\GateSync\Models\GateSubdomain;
use ZiadAbdelati\GateSync\Support\EggTagMatcher;

class GateSubdomainResource extends Resource
{
    protected static ?string $model = GateSubdomain::class;

    protected static string|\BackedEnum|null $navigationIcon = 'tabler-route';

    // Place the nav item just above "Settings" (sort 11) in the server panel.
    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        /** @var Server|null $server */
        $server = Filament::getTenant();

        if ($server === null || !parent::canAccess()) {
            return false;
        }

        $user = Filament::auth()->user();

        if (
            $user === null
            || (!$user->can('allocation.read', $server) && !$user->can('allocation.update', $server))
        ) {
            return false;
        }

        // Allow access when the server's egg matches the configured tags and
        // has a routable allocation, OR when a subdomain already exists so
        // owners can still view/remove it if the egg or allocation changed.
        return (static::hasAllowedEgg($server) && static::hasValidAllocation($server))
            || GateSubdomain::where('server_id', $server->id)->exists();
    }

    public static function canCreate(): bool
    {
        /** @var Server|null $server */
        $server = Filament::getTenant();

        return $server !== null
            && static::canModify($server)
            && static::hasAllowedEgg($server)
            && static::hasValidAllocation($server);
    }

    public static function canEdit(Model $record): bool
    {
        /** @var Server|null $server */
        $server = Filament::getTenant();

        return $server !== null && static::canModify($server);
    }

    public static function canDelete(Model $record): bool
    {
        /** @var Server|null $server */
        $server = Filament::getTenant();

        return $server !== null && static::canModify($server);
    }

    private static function canModify(Server $server): bool
    {
        return Filament::auth()->user()?->can('allocation.update', $server) ?? false;
    }

    private static function hasAllowedEgg(Server $server): bool
    {
        $server->loadMissing('egg');

        return EggTagMatcher::matches(
            $server->egg?->tags,
            config('gate-sync.allowed_egg_tags'),
        );
    }

    private static function hasValidAllocation(Server $server): bool
    {
        return $server->allocation !== null
            && !in_array(trim((string) $server->allocation->ip), ['', '0.0.0.0', '::'], true);
    }

    public static function getNavigationLabel(): string
    {
        return trans('gate-sync::strings.nav_label');
    }

    public static function getModelLabel(): string
    {
        return trans('gate-sync::strings.subdomain');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label(trans('gate-sync::strings.subdomain'))
                ->required()
                ->maxLength(63)
                ->regex('/^[a-z0-9]+$/')
                ->helperText(trans('gate-sync::strings.subdomain_help'))
                ->suffix(function () {
                    $suffix = ltrim(trim((string) config('gate-sync.domain_suffix')), '.');

                    return $suffix !== '' ? '.' . $suffix : '';
                })
                ->unique(ignoreRecord: true)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(trans('gate-sync::strings.connect_address'))
                    ->state(fn (GateSubdomain $record) => $record->fqdn)
                    ->weight(\Filament\Support\Enums\FontWeight::SemiBold)
                    ->icon('tabler-copy')
                    ->iconPosition(IconPosition::After)
                    ->copyable()
                    ->copyMessage(trans('gate-sync::strings.copied'))
                    ->tooltip(trans('gate-sync::strings.copy_tooltip')),
            ])
            ->recordActions([
                EditAction::make()
                    ->authorize(fn (GateSubdomain $record) => static::canEdit($record)),
                DeleteAction::make()
                    ->authorize(fn (GateSubdomain $record) => static::canDelete($record)),
            ])
            ->toolbarActions([
                CreateAction::make()
                    ->authorize(fn () => static::canCreate())
                    ->disabled(fn () => GateSubdomain::where('server_id', Filament::getTenant()->id)->exists())
                    ->action(function (array $data) {
                        /** @var Server $server */
                        $server = Filament::getTenant();
                        $data['server_id'] = $server->id;

                        return GateSubdomain::create($data);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGateSubdomains::route('/'),
        ];
    }
}
