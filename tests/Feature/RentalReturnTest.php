<?php

namespace Tests\Feature;

use App\Enums\EquipmentStatus;
use App\Enums\Role;
use App\Models\Equipment;
use App\Models\Rental;
use App\Models\RentalEquipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\CreatesUsers;
use Tests\TestCase;

class RentalReturnTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private function createEquipment(): Equipment
    {
        $equipment = new Equipment();
        $equipment->forceFill([
            'category' => '大背包', 'description' => '背包', 'member_price' => 10, 'normal_price' => 20,
            'status' => EquipmentStatus::BORROWED->value,
        ])->save();

        return $equipment;
    }

    private function createRental(User $renter, Equipment $equipment, ?string $returnedAt = null): Rental
    {
        $rental = new Rental();
        $rental->forceFill([
            'user_id' => $renter->id, 'rental_amount' => 10,
            'rental_date' => '2026-01-01', 'actual_return_date' => $returnedAt,
        ])->save();
        $item = new RentalEquipment();
        $item->forceFill(['equipment_id' => $equipment->id, 'rental_id' => $rental->id])->save();

        return $rental;
    }

    public function test_user_cannot_return_another_users_rental(): void
    {
        $equipment = $this->createEquipment();
        $rental = $this->createRental($this->createUser(), $equipment);

        $this->actingAs($this->createUser(Role::WEB_ADMIN))
            ->post(route('rental.returnPersonalRental', $rental->id))
            ->assertForbidden();

        $this->assertNull($rental->fresh()->actual_return_date);
        $this->assertEquals(EquipmentStatus::BORROWED->value, $equipment->fresh()->status);
    }

    public function test_renter_can_return_own_rental(): void
    {
        $renter = $this->createUser();
        $equipment = $this->createEquipment();
        $rental = $this->createRental($renter, $equipment);

        $this->actingAs($renter)
            ->post(route('rental.returnPersonalRental', $rental->id))
            ->assertRedirect();

        $this->assertNotNull($rental->fresh()->actual_return_date);
        $this->assertEquals(EquipmentStatus::NOT_BORROWED->value, $equipment->fresh()->status);
    }

    /** 重送舊的歸還請求，不能把已被下一位借走的裝備變成可借 */
    public function test_returning_twice_does_not_release_equipment_rented_by_someone_else(): void
    {
        $previousRenter = $this->createUser();
        $equipment = $this->createEquipment();
        $oldRental = $this->createRental($previousRenter, $equipment, '2026-01-05');
        $this->createRental($this->createUser(), $equipment);

        $this->actingAs($previousRenter)
            ->post(route('rental.returnPersonalRental', $oldRental->id))
            ->assertRedirect();

        $this->assertSame('2026-01-05', $oldRental->fresh()->actual_return_date);
        $this->assertEquals(EquipmentStatus::BORROWED->value, $equipment->fresh()->status);
    }

    /** 檢查「是否已歸還」前要先鎖定紀錄，否則同時送出的兩個請求都會通過 */
    public function test_rental_is_locked_before_checking_return_state(): void
    {
        $renter = $this->createUser();
        $rental = $this->createRental($renter, $this->createEquipment());
        DB::enableQueryLog();

        $this->actingAs($renter)->post(route('rental.returnPersonalRental', $rental->id));

        $reads = array_filter(array_column(DB::getQueryLog(), 'query'), fn ($sql) => str_starts_with($sql, 'select * from `rentals`'));
        $this->assertNotEmpty($reads);
        $this->assertStringEndsWith('for update', reset($reads));
    }
}
