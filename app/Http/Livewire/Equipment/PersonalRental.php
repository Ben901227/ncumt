<?php

namespace App\Http\Livewire\Equipment;

use App\Enums\EquipmentStatus;
use App\Models\Equipment;
use App\Models\Rental;
use App\Models\RentalEquipment;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class PersonalRental extends Component
{
    use WithPagination;

    public array $rentalEquipmentMap = [];

    public string $selectedCategory = '大背包';

    public int $rentalAmount = 0;

    protected string $paginationTheme = 'bootstrap';

    public function selectCategory($category): void
    {
        $this->selectedCategory = $category;
        $this->resetPage();
    }

    public function addToRentalList(int $equipmentId): void
    {
        $equipment = Equipment::find($equipmentId);

        if (!$equipment || $equipment->status !== EquipmentStatus::NOT_BORROWED->value) {
            session()->flash('status', '裝備已被借出！');
            return;
        }

        // 添加到租借清單
        if (!isset($this->rentalEquipmentMap[$equipmentId])) {
            $this->rentalEquipmentMap[$equipmentId] = [
                'equipment' => $equipment,
                'price' => $equipment->getPrice()
            ];
            $this->rentalAmount += $equipment->getPrice();
            session()->flash('status', "$equipment->category $equipment->equipment_oid 已加入租借清單！");
        }
    }

    public function removeFromRentalList(int $equipmentId): void
    {
        $equipment = Equipment::find($equipmentId);

        // 從租借清單中移除該裝備
        if (isset($this->rentalEquipmentMap[$equipmentId])) {
            unset($this->rentalEquipmentMap[$equipmentId]);
            $this->rentalAmount -= $equipment->getPrice();
            session()->flash('status', "裝備已移出租借清單！");
        }
    }

    /** @noinspection PhpMissingReturnTypeInspection */
    public function confirmRental()
    {
        // 清單與金額都存在前端、可被竄改，只取裝備 ID，其餘以資料庫為準
        $equipmentIds = array_keys($this->rentalEquipmentMap);

        if (empty($equipmentIds)) {
            session()->flash('error', '租借清單是空的，請先加入裝備！');
            return;
        }

        $isRented = DB::transaction(function () use ($equipmentIds) {
            // 鎖定裝備，避免兩人同時租到同一件
            $equipments = Equipment::whereIn('id', $equipmentIds)->orderBy('id')->lockForUpdate()->get();
            $available = $equipments->where('status', EquipmentStatus::NOT_BORROWED->value);

            if ($available->count() !== count($equipmentIds)) {
                $this->setRentalList($available);
                return false;
            }

            Equipment::whereIn('id', $available->modelKeys())
                ->update(['status' => EquipmentStatus::BORROWED->value]);
            $this->newRentalEquipmentList($this->newRental($this->totalPrice($available)), $available->modelKeys());

            return true;
        });

        if (!$isRented) {
            session()->flash('error', '部分裝備已無法租借，已從清單移除，請確認後再送出！');
            return;
        }

        $this->reset();

        return redirect()->route('rental.personalRentalRecord')->with('status','租借成功，請確認租借資訊');
    }

    public function render(): Factory|View|Application
    {
        $equipments = Equipment::where('category', $this->selectedCategory)->where('status', EquipmentStatus::NOT_BORROWED->value)->paginate(4);

        return view('livewire.equipment.personal-rental', ['equipments' => $equipments]);
    }

    private function newRental(int $amount): int
    {
        $rental = new Rental();
        $rental->user_id = Auth::user()->id;
        $rental->rental_amount = $amount;
        $rental->rental_date = date('Y-m-d');
        $rental->save();
        return $rental->id;
    }

    private function newRentalEquipmentList(int $rentalId, array $equipmentIdList): void
    {
        foreach ($equipmentIdList as $equipmentId) {
            $rentalEquipment = new RentalEquipment();
            $rentalEquipment->equipment_id = $equipmentId;
            $rentalEquipment->rental_id = $rentalId;
            $rentalEquipment->save();
        }
    }

    private function totalPrice(Collection $equipments): int
    {
        return $equipments->sum(fn (Equipment $equipment) => $equipment->getPrice());
    }

    /**
     * 以資料庫的裝備重建租借清單與金額
     */
    private function setRentalList(Collection $equipments): void
    {
        $this->rentalEquipmentMap = $equipments->mapWithKeys(fn (Equipment $equipment) => [
            $equipment->id => ['equipment' => $equipment, 'price' => $equipment->getPrice()],
        ])->all();
        $this->rentalAmount = $this->totalPrice($equipments);
    }

    /**
     * 觸發滾動到頂端
     * @return void
     */
    public function updatedPage(): void
    {
        $this->dispatchBrowserEvent('scroll-to-top');
    }
}
