<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// The deploy script runs db:seed-if-empty: an empty database gets the sample data, one with data is left alone.
class SeedIfEmptyTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_empty_database_gets_the_sample_data(): void
    {
        $this->assertSame(0, Product::count());

        $this->artisan('db:seed-if-empty')->assertSuccessful();

        $this->assertSame(6, Product::count());
        $this->assertGreaterThan(0, Category::count());
        $this->assertTrue(User::where('email', 'admin@example.com')->exists());
    }

    public function test_a_database_with_data_is_left_alone(): void
    {
        $category = Category::create(['category_name' => 'Our own category']);
        Product::create(['category_id' => $category->category_id, 'product_name' => 'Our own product', 'unit_price' => 100]);

        $this->artisan('db:seed-if-empty')->assertSuccessful();

        $this->assertSame(1, Product::count());
        $this->assertSame('Our own product', Product::first()->product_name);
        $this->assertFalse(User::where('email', 'admin@example.com')->exists());
    }
}
