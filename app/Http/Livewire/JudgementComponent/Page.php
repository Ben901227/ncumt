<?php

namespace App\Http\Livewire\JudgementComponent;

use App\Models\Judgement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\WithPagination;

class Page extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    protected $listeners = ['reloadJudgements'];

    public $amountOfPage = 10;
    public $searchTerm = ''; // 新增搜尋字詞
    public $selectedLevel = ''; // 新增篩選等級
    public function performSearch() // 執行搜尋
    {
        $this->resetPage();
    }
    public function clearSearch() // 清除搜尋
    {
        $this->searchTerm = '';
        $this->resetPage();
    }

    // 條件改變時回到第一頁，否則停在後面的頁數會看到空白結果
    public function updatedSearchTerm()
    {
        $this->resetPage();
    }

    public function updatedSelectedLevel()
    {
        $this->resetPage();
    }

    private function filteredJudgements(): Builder
    {
        return Judgement::query()
            ->when($this->searchTerm, fn ($query, $name) => $query->where('name', 'like', "%{$name}%"))
            ->when($this->selectedLevel, fn ($query, $level) => $query->where('result_level', 'like', "{$level}%"));
    }

    public function render()
    {
        $levelArray = ["一", "二", "三a", "三b", "四a", "四b"];
        $result_levelArray = ['S', 'A', 'B', 'C', 'D'];
        $judgementsColumnName = Schema::getColumnListing('judgements');
        $amountOfJudgementColumns = count($judgementsColumnName);

        $judgements = $this->filteredJudgements()->orderBy('updated_at', 'desc')->paginate($this->amountOfPage);

        return view('livewire.judgement-component.page', [
            'judgements' => $judgements,
            'levelArray' => $levelArray,
            'result_levelArray' => $result_levelArray,
            'amountOfPage' => $this->amountOfPage,
            'amountOfJudgementColumns' => $amountOfJudgementColumns,
        ]);
    }

    public function reloadJudgements()
    {
        $this->resetPage();
    }

    public function deleteJudgement($id)
    {
        // 此頁為公開頁面，Livewire 方法可被任何人直接呼叫
        abort_unless(Auth::user()?->isOfficer(), 403);

        Judgement::findOrFail($id)->delete();
        // 畫面不會重新載入，用 now() 只在這次更新顯示
        session()->now('status', '評分紀錄刪除成功！');

        $lastPage = max(1, (int) ceil($this->filteredJudgements()->count() / $this->amountOfPage));
        $this->setPage(min($this->getPage(), $lastPage));
    }
}
