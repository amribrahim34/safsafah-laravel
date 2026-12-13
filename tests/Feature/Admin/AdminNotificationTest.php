<?php

use App\Enums\OrderStatusEnum;
use App\Models\Admin;
use App\Models\AdminNotification;
use App\Models\Collaborator;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Admin::factory()->create(['name' => 'Amr']);
    $this->other = Admin::factory()->create(['name' => 'Mona']);
});

it('tells every admin about a new order', function () {
    $order = Order::factory()->create(['total' => 1250, 'status' => OrderStatusEnum::PENDING->value]);

    $rows = AdminNotification::all();
    expect($rows)->toHaveCount(2)
        ->and($rows->pluck('type')->unique()->all())->toBe(['order_created'])
        ->and($rows[0]->link)->toBe("/orders/{$order->id}")
        ->and($rows[0]->body)->toContain('1,250 ج.م')
        ->and($rows->whereNull('read_at'))->toHaveCount(2);
});

it('says the customer canceled', function () {
    $user = User::factory()->create();
    $order = Order::factory()->create(['user_id' => $user->id, 'status' => OrderStatusEnum::PENDING->value]);
    AdminNotification::query()->delete();

    Sanctum::actingAs($user);
    $order->update(['status' => OrderStatusEnum::CANCELED->value]);

    $row = AdminNotification::where('admin_id', $this->admin->id)->sole();
    expect($row->type)->toBe('order_canceled')
        ->and($row->body)->toContain('بواسطة العميل')
        ->and($row->read_at)->toBeNull();
});

it('names the admin who changed a status and leaves it read for them only', function () {
    $order = Order::factory()->create(['status' => OrderStatusEnum::PENDING->value]);
    AdminNotification::query()->delete();

    Sanctum::actingAs($this->admin);
    $this->putJson("/api/admin/orders/{$order->id}", ['status' => OrderStatusEnum::SHIPPED->value])->assertOk();

    $mine = AdminNotification::where('admin_id', $this->admin->id)->sole();
    $theirs = AdminNotification::where('admin_id', $this->other->id)->sole();
    expect($theirs->type)->toBe('order_status')
        ->and($theirs->body)->toContain('من «قيد الانتظار» إلى «تم الشحن» · بواسطة Amr')
        ->and($theirs->read_at)->toBeNull()
        ->and($mine->read_at)->not->toBeNull();
});

it('ignores edits that leave the status alone', function () {
    $order = Order::factory()->create(['status' => OrderStatusEnum::PENDING->value]);
    AdminNotification::query()->delete();

    $order->update(['total' => 99]);

    expect(AdminNotification::count())->toBe(0);
});

it('tells admins about a new collaborator application and a re-application', function () {
    $collaborator = Collaborator::factory()->create(['status' => 'PENDING']);
    expect(AdminNotification::where('type', 'collaborator_applied')->count())->toBe(2);

    $collaborator->update(['status' => 'REJECTED']);
    $collaborator->update(['status' => 'PENDING']);
    expect(AdminNotification::where('type', 'collaborator_applied')->count())->toBe(4);
});

it('never breaks the order when notifications cannot be written', function () {
    Schema::drop('admin_notifications');

    $order = Order::factory()->create();

    expect($order->exists)->toBeTrue();
});

it('lists, counts and marks only my own notifications', function () {
    Order::factory()->count(2)->create();
    Sanctum::actingAs($this->admin);

    $list = $this->getJson('/api/admin/notifications')->assertOk()->assertJsonPath('unread_count', 2);
    expect($list->json('data'))->toHaveCount(2);

    $theirs = AdminNotification::where('admin_id', $this->other->id)->first();
    $this->postJson("/api/admin/notifications/{$theirs->id}/read")->assertNotFound();

    $this->postJson('/api/admin/notifications/'.$list->json('data.0.id').'/read')->assertJsonPath('unread_count', 1);
    $this->postJson('/api/admin/notifications/read-all')->assertJsonPath('unread_count', 0);
    expect(AdminNotification::where('admin_id', $this->other->id)->whereNull('read_at')->count())->toBe(2);
});

it('is closed to customers', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/admin/notifications')->assertForbidden();
});
