<?php

namespace App\Filament\Clusters\Admin\Resources\Employees\Pages;

use Filament\Resources\Pages\CreateRecord;
use App\Filament\Clusters\Admin\Resources\Employees\EmployeeResource;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;
}
