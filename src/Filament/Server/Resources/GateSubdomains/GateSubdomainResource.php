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
use ZiadAbdelati\GateSync\Filament\Server\Resources\GateSubdomains\Pages\ListGateSubdomains;
use ZiadAbdelati\GateSync\Models\GateSubdomain;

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

        if ($server === null) {
            return false;
        }

        return parent::canAccess()
            && $server->allocation
            && !in_array($server->allocation->ip, ['0.0.0.0', '::']);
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
                ->regex('/^[a-z0-9]+$/')
                ->helperText(trans('gate-sync::strings.subdomain_help'))
                ->suffix(fn () => config('gate-sync.domain_suffix'))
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
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                CreateAction::make()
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
