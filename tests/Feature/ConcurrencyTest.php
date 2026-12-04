<?php

namespace Tests\Feature;

use App\Actions\Customer\DeleteCustomer;
use App\Actions\Order\ChangeOrderStatus;
use App\Actions\Order\CreateOrder;
use App\Enums\OrderStatus;
use App\Exceptions\CustomerHasActiveOrdersException;
use App\Exceptions\InvalidStatusTransitionException;
use App\Models\Customer;
use App\Models\Order;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Proves the row locks with two real database connections. While the first connection is paused
 * in the middle of an Action, a competing Action runs on the second one and must be made to wait.
 *
 * DatabaseTruncation is used instead of RefreshDatabase: data has to be committed
 * so that the second connection can see it.
 */
class ConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    private const SECOND = 'second';

    /** Skip before DatabaseTruncation runs, so other tests keep an untouched database state. */
    protected function setUpTraits()
    {
        if (! $this->supportsRowLocks()) {
            $this->markTestSkipped('Row locks can only be verified on MySQL or MariaDB.');
        }

        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.'.self::SECOND => config('database.connections.'.DB::getDefaultConnection())]);

        // Give up quickly instead of waiting for the default 50 seconds.
        DB::connection(self::SECOND)->statement('SET SESSION innodb_lock_wait_timeout = 1');
    }

    protected function tearDown(): void
    {
        if ($this->supportsRowLocks()) {
            DB::purge(self::SECOND);

            // Committed rows must not leak into the tests that run afterwards.
            foreach (['order_items', 'orders', 'customers'] as $table) {
                DB::table($table)->delete();
            }
        }

        parent::tearDown();
    }

    private function supportsRowLocks(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    public function test_a_customer_cannot_be_deleted_while_an_order_is_being_created(): void
    {
        $customer = Customer::factory()->create();
        $competitor = null;

        // Fires before the order is inserted, so only the explicit shared lock is held at this point.
        Order::creating($this->interruptOnce(function () use ($customer, &$competitor): void {
            $competitor = $this->runOnSecondConnection(fn () => app(DeleteCustomer::class)->handle($customer));
        }));

        app(CreateOrder::class)->handle($customer->id, $this->items());

        $this->assertBlockedByLock($competitor);
        $this->assertNotSoftDeleted($customer);

        // Once the order is committed, the delete gets through the lock and hits the business rule.
        $this->assertInstanceOf(
            CustomerHasActiveOrdersException::class,
            $this->runOnSecondConnection(fn () => app(DeleteCustomer::class)->handle($customer)),
        );
    }

    public function test_an_order_cannot_be_created_while_the_customer_is_being_deleted(): void
    {
        $customer = Customer::factory()->create();
        $competitor = null;

        // Fires after the active order check and before the delete is written.
        Customer::deleting($this->interruptOnce(function () use ($customer, &$competitor): void {
            $competitor = $this->runOnSecondConnection(
                fn () => app(CreateOrder::class)->handle($customer->id, $this->items()),
            );
        }));

        app(DeleteCustomer::class)->handle($customer);

        $this->assertBlockedByLock($competitor);
        $this->assertSoftDeleted($customer);
        $this->assertDatabaseCount('orders', 0);

        $this->assertInstanceOf(
            ValidationException::class,
            $this->runOnSecondConnection(fn () => app(CreateOrder::class)->handle($customer->id, $this->items())),
        );
    }

    public function test_two_status_changes_on_the_same_order_cannot_overlap(): void
    {
        $order = Order::factory()->status(OrderStatus::Processing)->create();
        $competitor = null;

        Order::updating($this->interruptOnce(function () use ($order, &$competitor): void {
            $competitor = $this->runOnSecondConnection(
                fn () => app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled),
            );
        }));

        app(ChangeOrderStatus::class)->handle($order, OrderStatus::Completed);

        $this->assertBlockedByLock($competitor);
        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);

        // The late request now sees the final status and is rejected.
        $this->assertInstanceOf(
            InvalidStatusTransitionException::class,
            $this->runOnSecondConnection(fn () => app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled)),
        );
    }

    private function runOnSecondConnection(Closure $callback): ?\Throwable
    {
        $original = DB::getDefaultConnection();
        DB::setDefaultConnection(self::SECOND);

        try {
            $callback();

            return null;
        } catch (\Throwable $e) {
            return $e;
        } finally {
            DB::setDefaultConnection($original);
        }
    }

    /** Model listeners also fire for the competing connection, so the interruption must not recurse. */
    private function interruptOnce(Closure $callback): Closure
    {
        return function () use ($callback): void {
            static $done = false;

            if (! $done) {
                $done = true;
                $callback();
            }
        };
    }

    private function assertBlockedByLock(?\Throwable $e): void
    {
        $this->assertInstanceOf(QueryException::class, $e, 'The competing operation was not blocked.');
        $this->assertStringContainsString('Lock wait timeout exceeded', $e->getMessage());
    }

    private function items(): array
    {
        return [['product_name' => 'Keyboard', 'quantity' => 1, 'price' => 1000]];
    }
}
