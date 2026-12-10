<?php

namespace App\Filament\Clusters\Admin;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Support\Icons\Heroicon;

class AdminCluster extends Cluster
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::PaperClip;

    public static function canAccess(): bool
    {
        return setting('admin_module');
    }
}
