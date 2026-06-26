<?php

namespace ZiadAbdelati\GateSync\Filament\Server\Resources\GateSubdomains\Pages;

use Filament\Resources\Pages\ListRecords;
use ZiadAbdelati\GateSync\Filament\Server\Resources\GateSubdomains\GateSubdomainResource;

class ListGateSubdomains extends ListRecords
{
    protected static string $resource = GateSubdomainResource::class;

    public function getBreadcrumbs(): array
    {
        return [];
    }
}
