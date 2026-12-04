<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_customer_can_be_created_listed_viewed_and_updated(): void
    {
        $id = $this->postJson('/api/customers', [
            'name' => 'Budi', 'email' => 'budi@example.com', 'phone' => '081234567890',
        ])->assertCreated()->json('data.id');

        $this->getJson('/api/customers')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/customers/{$id}")->assertOk()->assertJsonPath('data.email', 'budi@example.com');

        $this->patchJson("/api/customers/{$id}", ['name' => 'Budi Santoso', 'email' => 'budi@example.com'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Budi Santoso');
    }

    public function test_email_must_be_unique(): void
    {
        $existing = Customer::factory()->create();
        $other = Customer::factory()->create();

        $this->postJson('/api/customers', ['name' => 'X', 'email' => $existing->email, 'phone' => '081234567890'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->patchJson("/api/customers/{$other->id}", ['email' => $existing->email])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_a_duplicate_email_that_slips_past_validation_returns_422(): void
    {
        // Simulates a concurrent request that inserts the same email after validation has passed.
        Customer::creating(function (Customer $customer): void {
            DB::table('customers')->insert(['name' => 'First', 'email' => $customer->email, 'phone' => '081234567890']);
        });

        $this->postJson('/api/customers', ['name' => 'Second', 'email' => 'race@example.com', 'phone' => '081234567890'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_required_fields_are_validated(): void
    {
        $this->postJson('/api/customers', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'phone']);
    }

    public function test_unknown_customer_returns_a_clean_404(): void
    {
        $this->getJson('/api/customers/999')->assertNotFound()->assertExactJson(['message' => 'Resource not found.']);
    }
}
