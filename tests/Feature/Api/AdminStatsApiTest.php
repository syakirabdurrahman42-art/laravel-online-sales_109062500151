<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\ShippingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminStatsApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $email, string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $email,
            'password' => 'password123',
            'role' => $role,
        ]);
    }

    private function makeOrder(User $customer, ShippingService $shipping, string $status, float $grandTotal): Order
    {
        return Order::create([
            'code' => 'ORD-TEST-'.uniqid(),
            'user_id' => $customer->id,
            'shipping_service_id' => $shipping->id,
            'recipient_name' => 'Penerima',
            'phone' => '081234567890',
            'address' => 'Purwokerto',
            'shipping_courier' => $shipping->courier,
            'shipping_service' => $shipping->service,
            'shipping_eta' => $shipping->eta,
            'subtotal' => $grandTotal - 20000,
            'shipping_cost' => 20000,
            'grand_total' => $grandTotal,
            'status' => $status,
            'ordered_at' => now(),
        ]);
    }

    public function test_admin_can_read_order_statistics(): void
    {
        $admin = $this->makeUser('admin@example.com', 'admin');
        $customer = $this->makeUser('customer@example.com', 'customer');
        $shipping = ShippingService::create([
            'courier' => 'JNE',
            'service' => 'REG',
            'eta' => '2-3 hari',
            'cost' => 20000,
            'is_active' => true,
        ]);

        $this->makeOrder($customer, $shipping, 'pending', 100000);
        $this->makeOrder($customer, $shipping, 'completed', 300000);
        $this->makeOrder($customer, $shipping, 'completed', 200000);

        Sanctum::actingAs($admin, ['admin']);

        $this->getJson('/api/v1/admin/stats')
            ->assertOk()
            ->assertJsonPath('data.total_orders', 3)
            ->assertJsonPath('data.orders_by_status.pending', 1)
            ->assertJsonPath('data.orders_by_status.completed', 2)
            ->assertJsonPath('data.orders_by_status.cancelled', 0)
            ->assertJsonPath('data.revenue_completed', fn ($value) => (float) $value === 500000.0);
    }

    public function test_customer_cannot_read_order_statistics(): void
    {
        $customer = $this->makeUser('customer@example.com', 'customer');

        Sanctum::actingAs($customer, ['customer']);

        $this->getJson('/api/v1/admin/stats')->assertForbidden();
    }

    public function test_guest_cannot_read_order_statistics(): void
    {
        $this->getJson('/api/v1/admin/stats')->assertUnauthorized();
    }
}