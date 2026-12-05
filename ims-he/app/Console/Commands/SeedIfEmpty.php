<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;

/**
 * Run on every deploy (start.sh): loads the sample data (categories, products, demo accounts) only when the
 * database has no catalog at all, e.g. a new or reset database. A database that already has data is left alone.
 */
class SeedIfEmpty extends Command
{
    protected $signature = 'db:seed-if-empty';

    protected $description = 'Load the sample data only when the database has no categories and no products.';

    public function handle(): int
    {
        if (Category::exists() || Product::exists()) {
            $this->info('The database already has data; nothing to seed.');

            return self::SUCCESS;
        }

        $this->info('The database is empty; loading the sample data.');
        $this->call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);

        return self::SUCCESS;
    }
}
