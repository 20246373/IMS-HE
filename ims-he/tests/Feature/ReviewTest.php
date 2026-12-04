<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductReview;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Customers rate and comment on each product of a completed online order, once per product per order.
class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->cat = Category::create(['category_name' => 'Hand Tools']);
    }

    private function product(string $name): Product
    {
        return Product::create([
            'category_id' => $this->cat->category_id, 'product_name' => $name, 'unit_price' => 350,
            'stock_quantity' => 10, 'reorder_level' => 0,
        ]);
    }

    private function customer(): Customer
    {
        static $n = 0;
        $n++;

        return Customer::create([
            'email' => "reviewer{$n}@example.com", 'password' => 'secret123', 'email_verified_at' => now(),
            'first_name' => 'Juan', 'last_name' => 'Cruz', 'contact_number' => '09171234567', 'address' => 'Baguio City',
        ]);
    }

    private function order(Customer $customer, Product $product, string $status = 'Completed'): Invoice
    {
        app(CartService::class)->add($customer, $product, 1);
        $order = app(CheckoutService::class)->placeOrder($customer, $customer->only(['first_name', 'last_name', 'contact_number', 'address']), 'Cash');
        $order->update(['status' => $status]);

        return $order;
    }

    public function test_customer_reviews_a_product_of_a_completed_order_and_it_shows_on_the_product_page(): void
    {
        $customer = $this->customer();
        $hammer = $this->product('Claw Hammer');
        $order = $this->order($customer, $hammer);

        // My Orders offers Add Review for the completed order; the receipt no longer carries the review form.
        $this->actingAs($customer, 'customer')->get(route('customer.orders.index'))
            ->assertOk()->assertSee('Add Review')->assertSee('View Receipt');
        $this->actingAs($customer, 'customer')->get(route('customer.orders.show', $order))
            ->assertOk()->assertDontSee('Rate your items')->assertDontSee('Submit review');
        $this->actingAs($customer, 'customer')->get(route('customer.reviews.create', $order))
            ->assertOk()->assertSee('Submit review');

        $this->actingAs($customer, 'customer')->post(route('customer.reviews.store', $order), [
            'product_id' => $hammer->product_id, 'rating' => 4, 'comment' => 'Solid and well balanced.',
        ])->assertRedirect(route('customer.reviews.create', $order))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('product_reviews', [
            'invoice_id' => $order->invoice_id, 'customer_id' => $customer->customer_id,
            'product_id' => $hammer->product_id, 'rating' => 4, 'comment' => 'Solid and well balanced.',
        ]);
        $this->assertDatabaseHas('audit_logs', ['customer_id' => $customer->customer_id, 'action' => 'Reviewed', 'table_name' => 'product_reviews']);

        // The review page now shows the rating instead of the form, and the storefront shows the review.
        $this->actingAs($customer, 'customer')->get(route('customer.reviews.create', $order))
            ->assertSee('Solid and well balanced.')->assertDontSee('Submit review');
        $this->actingAs($customer, 'customer')->get(route('customer.orders.index'))
            ->assertDontSee('Add Review')->assertSee('View Review');
        $this->get(route('catalog.show', $hammer))
            ->assertSee('4.0')->assertSee('1 review')->assertSee('Solid and well balanced.')->assertSee('Juan C.');
    }

    public function test_a_review_can_include_photos_which_show_on_the_product_page(): void
    {
        $customer = $this->customer();
        $hammer = $this->product('Claw Hammer');
        $order = $this->order($customer, $hammer);

        $this->actingAs($customer, 'customer')->post(route('customer.reviews.store', $order), [
            'product_id' => $hammer->product_id, 'rating' => 5, 'comment' => 'Looks great.',
            'photos' => [UploadedFile::fake()->image('a.jpg', 200, 200), UploadedFile::fake()->image('b.png', 200, 200)],
        ])->assertSessionHasNoErrors();

        $review = ProductReview::firstOrFail();
        $this->assertCount(2, $review->photos);
        foreach ($review->photos as $photo) {
            Storage::disk('public')->assertExists($photo->path);
        }

        $this->get(route('catalog.show', $hammer))->assertSee($review->photos->first()->url(), false);
    }

    public function test_review_photos_must_be_images_and_are_limited_in_number(): void
    {
        $customer = $this->customer();
        $hammer = $this->product('Claw Hammer');
        $order = $this->order($customer, $hammer);
        $payload = ['product_id' => $hammer->product_id, 'rating' => 5];

        $this->actingAs($customer, 'customer')->post(route('customer.reviews.store', $order), $payload + [
            'photos' => [UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf')],
        ])->assertSessionHasErrors('photos.0');

        $this->actingAs($customer, 'customer')->post(route('customer.reviews.store', $order), $payload + [
            'photos' => array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg", 100, 100), range(1, ProductReview::MAX_PHOTOS + 1)),
        ])->assertSessionHasErrors('photos');

        $this->assertSame(0, ProductReview::count());
    }

    public function test_the_review_page_is_only_for_completed_orders_of_the_customer(): void
    {
        $customer = $this->customer();
        $pending = $this->order($customer, $this->product('Claw Hammer'), 'Pending');
        $done = $this->order($customer, $this->product('Drill'));

        $this->actingAs($customer, 'customer')->get(route('customer.reviews.create', $pending))
            ->assertRedirect(route('customer.orders.index'))->assertSessionHas('warning');
        $this->actingAs($this->customer(), 'customer')->get(route('customer.reviews.create', $done))->assertNotFound();
    }

    public function test_a_product_page_without_reviews_says_so(): void
    {
        $this->get(route('catalog.show', $this->product('Claw Hammer')))->assertOk()->assertSee('No reviews yet');
    }

    public function test_each_product_of_an_order_can_be_reviewed_only_once(): void
    {
        $customer = $this->customer();
        $hammer = $this->product('Claw Hammer');
        $order = $this->order($customer, $hammer);
        $payload = ['product_id' => $hammer->product_id, 'rating' => 5];

        $this->actingAs($customer, 'customer')->post(route('customer.reviews.store', $order), $payload)->assertSessionHasNoErrors();
        $this->actingAs($customer, 'customer')->post(route('customer.reviews.store', $order), $payload)->assertSessionHasErrors('review');

        $this->assertSame(1, ProductReview::count());
    }

    public function test_the_rating_must_be_one_to_five(): void
    {
        $customer = $this->customer();
        $hammer = $this->product('Claw Hammer');
        $order = $this->order($customer, $hammer);

        foreach ([0, 6, null] as $rating) {
            $this->actingAs($customer, 'customer')->post(route('customer.reviews.store', $order), [
                'product_id' => $hammer->product_id, 'rating' => $rating,
            ])->assertSessionHasErrors('rating');
        }

        $this->assertSame(0, ProductReview::count());
    }

    public function test_only_completed_orders_of_the_customer_can_be_reviewed(): void
    {
        $customer = $this->customer();
        $hammer = $this->product('Claw Hammer');
        $pending = $this->order($customer, $hammer, 'Pending');
        $payload = ['product_id' => $hammer->product_id, 'rating' => 5];

        $this->actingAs($customer, 'customer')->post(route('customer.reviews.store', $pending), $payload)->assertSessionHasErrors('review');

        // Another customer's order is not found; a product that is not in the order is refused.
        $done = $this->order($customer, $hammer);
        $this->actingAs($this->customer(), 'customer')->post(route('customer.reviews.store', $done), $payload)->assertNotFound();
        $this->actingAs($customer, 'customer')->post(route('customer.reviews.store', $done), [
            'product_id' => $this->product('Drill')->product_id, 'rating' => 5,
        ])->assertSessionHasErrors('review');

        $this->assertSame(0, ProductReview::count());
    }
}
