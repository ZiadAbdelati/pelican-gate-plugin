<?php

namespace ZiadAbdelati\GateSync\Filament\Admin\Resources\Servers\RelationManagers;

use App\Models\Server;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use ZiadAbdelati\GateSync\Models\GateSubdomain;
use ZiadAbdelati\GateSync\Support\EggTagMatcher;

/**
 * @method Server getOwnerRecord()
 */
class GateSubdomainRelationManager extends RelationManager
{
    protected static string $relationship = 'gateSubdomains';

    protected static ?string $title = 'Gate Subdomain';

    protected static string|\BackedEnum|null $icon = 'tabler-route';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        if (!parent::canViewForRecord($ownerRecord, $pageClass)) {
            return false;
        }

        if (!$ownerRecord instanceof Server) {
            return false;
        }

        // Show when the server's egg matches the configured tags, OR when a
        // subdomain already exists so admins can still view or remove it.
        return static::hasAllowedEgg($ownerRecord)
            || $ownerRecord->gateSubdomains()->exists();
    }

    private static function hasAllowedEgg(Server $server): bool
    {
        $server->loadMissing('egg');

        return EggTagMatcher::matches(
            $server->egg?->tags,
            config('gate-sync.allowed_egg_tags'),
        );
    }

    public function form(Schema $schema): Schema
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

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(trans('gate-sync::strings.subdomain'))
                    ->state(fn (GateSubdomain $record) => $record->fqdn),
            ])
            ->headerActions([
                CreateAction::make()
                    ->disabled(function (): bool {
                        $server = $this->getOwnerRecord();

                        return !static::hasAllowedEgg($server)
                            || $server->gateSubdomains()->exists();
                    }),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
