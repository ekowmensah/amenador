<?php
namespace Modules\Pharmacy\Services;

use App\System;
use Illuminate\Database\Migrations\Migrator;

class Installer
{
    public function install(): void
    {
        $repository = app('migration.repository');
        if (!$repository->repositoryExists()) $repository->createRepository();
        (new Migrator($repository, app('db'), app('files'), app('events')))->run([__DIR__.'/../Database/Migrations']);
        System::updateOrCreate(['key' => 'pharmacy_version'], ['value' => config('pharmacy.module_version')]);
    }
}
