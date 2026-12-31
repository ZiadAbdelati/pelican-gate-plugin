<?php

namespace ZiadAbdelati\GateSync\Filament\Admin\Resources\Servers\RelationManagers;

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use ZiadAbdelati\GateSync\Models\GateSubdomain;

class GateSubdomainRelationManager extends RelationManager
{
    protected static string $relationship = 'gateSubdomains';

    protected static ?string $title = 'Gate Subdomain';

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
                    ->disabled(fn () => $this->getOwnerRecord()->gateSubdomains()->exists()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
