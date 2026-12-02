<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationDeletionTest extends TestCase
{
    private const PORTALS = [
        [UserRole::Customer, 'notifications.destroy', 'notifications.index'],
        [UserRole::Vendor, 'vendor.notifications.destroy', 'vendor.notifications.index'],
        [UserRole::Rider, 'rider.notifications.destroy', 'rider.notifications.index'],
    ];

    public function test_each_portal_can_delete_only_its_own_notification(): void
    {
        $this->createNotificationsTable();

        foreach (self::PORTALS as [$role, $deleteRoute, $indexRoute]) {
            $user = $this->user($role, random_int(1, 100000));
            $other = $this->user($role, random_int(100001, 200000));

            if ($role === UserRole::Vendor) {
                DB::table('vendor_profiles')->insert(['user_id' => $user->id]);
            }

            $ownedId = $this->insertNotification($user);
            $otherId = $this->insertNotification($other);

            $this->actingAs($user)
                ->delete(route($deleteRoute, $ownedId))
                ->assertRedirect(route($indexRoute));

            $this->assertDatabaseMissing('notifications', ['id' => $ownedId]);
            $this->assertDatabaseHas('notifications', ['id' => $otherId]);
        }
    }

    public function test_delete_all_removes_only_the_signed_in_users_notifications(): void
    {
        $this->createNotificationsTable();

        $user = $this->user(UserRole::Customer, 1);
        $other = $this->user(UserRole::Customer, 2);
        $ownedIds = [$this->insertNotification($user), $this->insertNotification($user)];
        $otherId = $this->insertNotification($other);

        $this->actingAs($user)
            ->delete(route('notifications.destroy-all'))
            ->assertRedirect(route('notifications.index'));

        foreach ($ownedIds as $id) {
            $this->assertDatabaseMissing('notifications', ['id' => $id]);
        }

        $this->assertDatabaseHas('notifications', ['id' => $otherId]);
    }

    private function createNotificationsTable(): void
    {
        Schema::dropIfExists('notifications');
        Schema::create('notifications', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('type');
            $table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('vendor_profiles');
        Schema::create('vendor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
        });
    }

    private function user(UserRole $role, int $id): User
    {
        $user = new User();
        $user->id = $id;
        $user->role = $role;
        $user->status = UserStatus::Approved;

        return $user;
    }

    private function insertNotification(User $user): string
    {
        $id = (string) Str::uuid();
        $now = now();

        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'App\\Notifications\\PortalNotice',
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => json_encode(['title' => 'Test notification']),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }
}
