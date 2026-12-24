<?php

namespace Tests\Feature;

use App\Enums\EquipmentStatus;
use App\Enums\Role;
use App\Http\Livewire\Equipment\PersonalRental;
use App\Models\Equipment;
use App\Models\Rental;
use App\Models\RentalEquipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesUsers;
use Tests\TestCase;

class PersonalRentalTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private function createEquipment(EquipmentStatus $status = EquipmentStatus::NOT_BORROWED): Equipment
    {
        $equipment = new Equipment();
        $equipment->forceFill([
            'category' => '大背包', 'description' => '背包', 'member_price' => 10, 'normal_price' => 20,
            'status' => $status->value,
        ])->save();

        return $equipment;
    }

    private function setStatus(Equipment $equipment, EquipmentStatus $status): void
    {
        Equipment::whereKey($equipment->id)->update(['status' => $status->value]);
    }

    public static function prices(): array
    {
        return ['member' => [Role::MEMBER, 20], 'non member' => [Role::NON_MEMBER, 40]];
    }

    #[DataProvider('prices')]
    public function test_confirm_creates_rental_with_price_for_role(Role $role, int $amount): void
    {
        $user = $this->createUser($role);
        $equipments = [$this->createEquipment(), $this->createEquipment()];
        $this->actingAs($user);

        Livewire::test(PersonalRental::class)
            ->call('addToRentalList', $equipments[0]->id)
            ->call('addToRentalList', $equipments[1]->id)
            ->call('confirmRental')
            ->assertRedirect(route('rental.personalRentalRecord'));

        $rental = Rental::sole();
        $this->assertEquals($user->id, $rental->user_id);
        $this->assertEquals($amount, $rental->rental_amount);
        $this->assertEquals([$equipments[0]->id, $equipments[1]->id], $rental->rentalEquipment->pluck('equipment_id')->all());
        foreach ($equipments as $equipment) {
            $this->assertEquals(EquipmentStatus::BORROWED->value, $equipment->fresh()->status);
        }
    }

    public function test_tampered_amount_and_price_are_ignored(): void
    {
        $equipment = $this->createEquipment();
        $this->actingAs($this->createUser());

        Livewire::test(PersonalRental::class)
            ->call('addToRentalList', $equipment->id)
            ->set('rentalEquipmentMap.' . $equipment->id . '.price', 0)
            ->set('rentalAmount', 0)
            ->call('confirmRental');

        $this->assertEquals(10, Rental::sole()->rental_amount);
    }

    public function test_empty_list_is_rejected(): void
    {
        $this->actingAs($this->createUser());

        Livewire::test(PersonalRental::class)
            ->call('confirmRental')
            ->assertNoRedirect()
            ->assertSee('租借清單是空的');

        $this->assertSame(0, Rental::count());
    }

    public static function unavailableStatuses(): array
    {
        return ['borrowed' => [EquipmentStatus::BORROWED], 'lost' => [EquipmentStatus::LOST]];
    }

    /**
     * 加入清單後才被別人借走：整筆拒絕，並把該裝備移出清單讓使用者重新確認
     */
    #[DataProvider('unavailableStatuses')]
    public function test_unavailable_equipment_rejects_whole_rental(EquipmentStatus $status): void
    {
        $available = $this->createEquipment();
        $taken = $this->createEquipment();
        $this->actingAs($this->createUser());

        $component = Livewire::test(PersonalRental::class)
            ->call('addToRentalList', $available->id)
            ->call('addToRentalList', $taken->id);
        $this->setStatus($taken, $status);

        $component->call('confirmRental')
            ->assertNoRedirect()
            ->assertSee('部分裝備已無法租借')
            ->assertSet('rentalAmount', 10);

        $this->assertSame([$available->id], array_keys($component->get('rentalEquipmentMap')));
        $this->assertSame(0, Rental::count());
        $this->assertEquals(EquipmentStatus::NOT_BORROWED->value, $available->fresh()->status);
        $this->assertEquals($status->value, $taken->fresh()->status);
    }

    /** 該種類全部借出時，畫面仍要顯示拒絕原因 */
    public function test_message_is_shown_when_category_has_no_equipment_left(): void
    {
        $equipment = $this->createEquipment();
        $this->actingAs($this->createUser());
        $component = Livewire::test(PersonalRental::class)->call('addToRentalList', $equipment->id);
        $this->setStatus($equipment, EquipmentStatus::BORROWED);

        $component->call('confirmRental')->assertSee('部分裝備已無法租借');
    }

    public function test_tampered_map_cannot_rent_borrowed_or_missing_equipment(): void
    {
        $borrowed = $this->createEquipment(EquipmentStatus::BORROWED);
        $this->actingAs($this->createUser());

        foreach ([$borrowed->id, 999999] as $id) {
            Livewire::test(PersonalRental::class)
                ->set('rentalEquipmentMap', [$id => ['price' => 0, 'equipment' => ['category' => '大背包', 'equipment_oid' => 1]]])
                ->call('confirmRental')
                ->assertNoRedirect();
        }

        $this->assertSame(0, Rental::count());
    }

    public function test_equipment_is_locked_inside_transaction(): void
    {
        $equipment = $this->createEquipment();
        $this->actingAs($this->createUser());
        $component = Livewire::test(PersonalRental::class)->call('addToRentalList', $equipment->id);
        $outerLevel = DB::transactionLevel();
        $lockLevels = [];
        DB::listen(function ($query) use (&$lockLevels) {
            if (str_contains($query->sql, 'equipments') && str_contains($query->sql, 'for update')) {
                $lockLevels[] = DB::transactionLevel();
            }
        });

        $component->call('confirmRental');

        $this->assertSame([$outerLevel + 1], $lockLevels);
    }

    public function test_failure_midway_leaves_nothing_behind(): void
    {
        $equipment = $this->createEquipment();
        $this->actingAs($this->createUser());
        $component = Livewire::test(PersonalRental::class)->call('addToRentalList', $equipment->id);
        RentalEquipment::creating(function () {
            throw new \RuntimeException('寫入失敗');
        });

        try {
            $component->call('confirmRental');
            $this->fail('應該要拋出例外');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('寫入失敗', $e->getMessage());
        }

        $this->assertSame(0, Rental::count());
        $this->assertEquals(EquipmentStatus::NOT_BORROWED->value, $equipment->fresh()->status);
    }
}
