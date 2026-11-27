<?php

namespace EnricoDeLazzari\BlobStorage;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class BlobStorageServiceProvider extends PackageServiceProvider
{
    public const string DRIVER = 'azure-blob';

    public function configurePackage(Package $package): void
    {
        $package->name('laravel-blob-storage');
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(BlobStorageDiskFactory::class);
    }

    public function packageBooted(): void
    {
        Storage::extend(self::DRIVER, function (Application $app, array $config) {
            return $app->make(BlobStorageDiskFactory::class)->make($config);
        });
    }
}
