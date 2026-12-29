<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Enums\Role;
use App\Http\Livewire\CourseVideo\Page as CourseVideoPage;
use App\Http\Livewire\JudgementComponent\Form as JudgementForm;
use App\Http\Livewire\JudgementComponent\Page as JudgementPage;
use App\Http\Livewire\RecordComponent\Page as RecordPage;
use App\Models\Course;
use App\Models\Judgement;
use App\Models\Record;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\CreatesUsers;
use Tests\TestCase;

/**
 * 升級安全網：列表元件的分頁、搜尋與篩選。
 */
class LivewireListingTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private function assertBrowserEvent($component, string $event): void
    {
        $component->assertDispatched($event);
    }

    private function assertReloadsJudgements($component): void
    {
        $component->assertDispatchedTo('judgement-component.page', 'reloadJudgements');
    }

    private function createJudgement(string $name, string $resultLevel = 'D', string $updatedAt = '2026-01-01'): Judgement
    {
        $judgement = new Judgement();
        $judgement->forceFill([
            'name' => $name, 'normal_day' => 1, 'abnormal_day' => 0, 'trip_tag' => 0, 'level' => 1, 'road' => 1,
            'terrain' => 1, 'plant' => 1, 'energy' => 1, 'water' => 0, 'score' => 10, 'result_level' => $resultLevel,
            'updated_at' => $updatedAt,
        ])->save();

        return $judgement;
    }

    public function test_records_are_paginated_newest_first(): void
    {
        foreach (range(1, 6) as $day) {
            $record = new Record();
            $record->forceFill([
                'name' => "紀錄{$day}號", 'description' => '簡介', 'category' => 1, 'image' => 'x.png', 'content' => '內容',
                'start_date' => "2026-01-0{$day}", 'end_date' => "2026-01-0{$day}",
            ])->save();
        }

        $component = Livewire::test(RecordPage::class)
            ->assertSeeInOrder(['紀錄6號', '紀錄5號', '紀錄4號', '紀錄3號', '紀錄2號'])
            ->assertDontSee('紀錄1號')
            ->call('gotoPage', 2)
            ->assertSee('紀錄1號')
            ->assertDontSee('紀錄2號');
        $this->assertBrowserEvent($component, 'scroll-to-top');

        $component->call('previousPage')->assertSee('紀錄6號')->assertDontSee('紀錄1號');
    }

    public function test_course_videos_are_paginated_newest_first(): void
    {
        foreach (range(1, 6) as $day) {
            $course = new Course();
            $course->forceFill([
                'title' => "社課{$day}號", 'description' => '簡介', 'image' => 'x.png', 'speaker' => '講師', 'location' => '教室',
                'videoURL' => 'https://example.com/v', 'start_date' => "2026-01-0{$day} 19:00", 'end_date' => "2026-01-0{$day} 21:00",
            ])->save();
        }

        $component = Livewire::test(CourseVideoPage::class)
            ->assertSeeInOrder(['社課6號', '社課5號', '社課4號', '社課3號', '社課2號'])
            ->assertDontSee('社課1號')
            ->call('nextPage')
            ->assertSee('社課1號')
            ->assertDontSee('社課2號');
        $this->assertBrowserEvent($component, 'scroll-to-top');
    }

    /** 分頁連結要用 Bootstrap 樣式，Livewire 3 預設是 Tailwind */
    public function test_pagination_links_use_bootstrap_markup(): void
    {
        foreach (range(1, 11) as $i) {
            $this->createJudgement("路線{$i}");
        }

        Livewire::test(JudgementPage::class)->assertSeeHtml('class="page-item active"')->assertSeeHtml('class="page-link"');
    }

    public function test_judgements_are_paginated_by_latest_update(): void
    {
        foreach (range(10, 20) as $day) {
            $this->createJudgement("路線{$day}號", 'D', "2026-01-{$day}");
        }

        Livewire::test(JudgementPage::class)
            ->assertSeeInOrder(['路線20號', '路線11號'])
            ->assertDontSee('路線10號')
            ->call('gotoPage', 2)
            ->assertSee('路線10號')
            ->assertDontSee('路線11號');
    }

    public function test_judgements_can_be_searched_by_name(): void
    {
        $this->createJudgement('玉山主峰');
        $this->createJudgement('雪山東峰');

        Livewire::test(JudgementPage::class)
            ->set('searchTerm', '玉山')
            ->call('performSearch')
            ->assertSee('玉山主峰')
            ->assertDontSee('雪山東峰')
            ->set('searchTerm', '不存在的路線')
            ->assertSee('目前沒有隊伍難度評分紀錄')
            ->call('clearSearch')
            ->assertSet('searchTerm', '')
            ->assertSee('玉山主峰')
            ->assertSee('雪山東峰');
    }

    public function test_judgements_can_be_filtered_by_level_and_name(): void
    {
        $this->createJudgement('甲路線', 'A-');
        $this->createJudgement('乙路線', 'A+');
        $this->createJudgement('丙路線', 'B');

        Livewire::test(JudgementPage::class)
            ->set('selectedLevel', 'A')
            ->assertSee('甲路線')->assertSee('乙路線')->assertDontSee('丙路線')
            ->set('searchTerm', '甲')
            ->assertSee('甲路線')->assertDontSee('乙路線')
            ->set('searchTerm', '')
            ->set('selectedLevel', '')
            ->assertSee('丙路線');
    }

    /** 符合條件的結果超過一頁時，也要能翻到下一頁 */
    public function test_filtered_judgements_can_be_paginated(): void
    {
        foreach (range(10, 20) as $day) {
            $this->createJudgement("路線{$day}號", 'A', "2026-01-{$day}");
        }

        Livewire::test(JudgementPage::class)
            ->set('selectedLevel', 'A')
            ->call('nextPage')
            ->assertSee('路線10號')
            ->assertDontSee('路線11號');
    }

    public function test_changing_the_filter_returns_to_the_first_page(): void
    {
        foreach (range(10, 20) as $day) {
            $this->createJudgement("路線{$day}號", 'A', "2026-01-{$day}");
        }

        Livewire::test(JudgementPage::class)
            ->call('gotoPage', 2)
            ->set('selectedLevel', 'A')
            ->assertSee('路線20號')
            ->call('gotoPage', 2)
            ->set('searchTerm', '路線')
            ->assertSee('路線20號');
    }

    /** 刪掉最後一頁僅剩的一筆時，要退回仍有資料的頁數 */
    public function test_deleting_the_only_item_on_a_filtered_page_shows_the_previous_page(): void
    {
        $this->actingAs($this->createUser(Role::GUIDE_MEMBER));
        foreach (range(10, 20) as $day) {
            $this->createJudgement("路線{$day}號", 'A', "2026-01-{$day}");
            $this->createJudgement("其他{$day}號", 'D', "2026-01-{$day}");
        }

        Livewire::test(JudgementPage::class)
            ->set('selectedLevel', 'A')
            ->call('gotoPage', 2)
            ->call('deleteJudgement', Judgement::where('name', '路線10號')->value('id'))
            ->assertSee('路線20號');
    }

    public function test_deleting_a_judgement_shows_a_message(): void
    {
        $this->actingAs($this->createUser(Role::GUIDE_MEMBER));
        $judgement = $this->createJudgement('玉山主峰');

        Livewire::test(JudgementPage::class)
            ->call('deleteJudgement', $judgement->id)
            ->assertSee('評分紀錄刪除成功！')
            ->assertSee('目前沒有隊伍難度評分紀錄');
    }

    public function test_course_video_shows_the_course_date(): void
    {
        $course = ['description' => '簡介', 'image' => 'x.png', 'speaker' => '講師', 'location' => '教室', 'videoURL' => 'https://example.com/v'];
        (new Course())->forceFill($course + ['title' => '新社課', 'start_date' => '2025-03-04 19:00', 'end_date' => '2025-03-04 21:00'])->save();
        // 早期的社課只有舊欄位 date
        (new Course())->forceFill($course + ['title' => '舊社課', 'date' => '2023-06-07'])->save();

        Livewire::test(CourseVideoPage::class)->assertSee('2025.03.04')->assertSee('2023.06.07');
    }

    /** 在後面的頁數搜尋時要回到第一頁，否則會看到空白結果 */
    public function test_searching_from_a_later_page_shows_results(): void
    {
        $this->createJudgement('玉山主峰', 'D', '2026-02-01');
        foreach (range(10, 20) as $day) {
            $this->createJudgement("路線{$day}號", 'D', "2026-01-{$day}");
        }

        Livewire::test(JudgementPage::class)
            ->call('gotoPage', 2)
            ->assertDontSee('玉山主峰')
            ->set('searchTerm', '玉山')
            ->call('performSearch')
            ->assertSee('玉山主峰');
    }

    public function test_saving_judgement_resets_form_and_tells_list_to_reload(): void
    {
        $this->actingAs($this->createUser(Role::GUIDE_MEMBER));

        $component = Livewire::test(JudgementForm::class, ['mode' => Mode::CREATE->value])
            ->set([
                'name' => '奇萊南華', 'normal_day' => 2, 'abnormal_day' => 1, 'trip_tag' => 1, 'level' => 2,
                'road' => 5, 'terrain' => 5, 'plant' => 5, 'energy' => 2, 'water' => 1,
            ])
            ->call('calculate')
            ->assertSet('totalScore', 91.0)
            ->assertSet('resultLevel', 'A')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('name', '');
        $this->assertReloadsJudgements($component);

        $judgement = Judgement::sole();
        $this->assertEquals(['奇萊南華', 91, 'A'], [$judgement->name, $judgement->score, $judgement->result_level]);
    }

    /** 計算後再改欄位直接儲存，要存新的分數，不是畫面上那次計算的 */
    public function test_saving_after_changing_a_field_stores_the_new_score(): void
    {
        $this->actingAs($this->createUser(Role::GUIDE_MEMBER));

        Livewire::test(JudgementForm::class, ['mode' => Mode::CREATE->value])
            ->set([
                'name' => '奇萊南華', 'normal_day' => 2, 'abnormal_day' => 1, 'trip_tag' => 1, 'level' => 2,
                'road' => 5, 'terrain' => 5, 'plant' => 5, 'energy' => 2, 'water' => 1,
            ])
            ->call('calculate')
            ->set('level', 5)
            ->call('submit')
            ->assertHasNoErrors();

        $judgement = Judgement::sole();
        $this->assertEquals([5, 116, 'S+'], [$judgement->level, $judgement->score, $judgement->result_level]);
    }

    public function test_editing_without_calculating_stores_the_new_score(): void
    {
        $judgement = $this->createJudgement('玉山主峰');
        $this->actingAs($this->createUser(Role::GUIDE_MEMBER));

        Livewire::test(JudgementForm::class, ['mode' => Mode::EDIT->value, 'judgementId' => $judgement->id])
            ->set('level', 5)
            ->call('submit')
            ->assertRedirect(route('judgement.index'));

        $judgement->refresh();
        $this->assertEquals([5, 69, 'B'], [$judgement->level, $judgement->score, $judgement->result_level]);
    }

    /** 資料庫存不下的值要提示，不能出現 500 */
    public function test_judgement_form_rejects_values_too_large_to_store(): void
    {
        $this->actingAs($this->createUser(Role::GUIDE_MEMBER));

        Livewire::test(JudgementForm::class, ['mode' => Mode::CREATE->value])
            ->set([
                'name' => str_repeat('山', 256), 'normal_day' => 99999999999, 'abnormal_day' => 99999999999, 'level' => 0,
                'road' => 0, 'terrain' => 0, 'plant' => 0, 'energy' => 0, 'water' => 99999999999,
            ])
            ->call('submit')
            ->assertHasErrors(['name' => 'max', 'normal_day' => 'max', 'abnormal_day' => 'max', 'water' => 'max'])
            ->assertSee('路線名稱不能超過 255 個字')
            ->assertSee('傳統路天數不得大於 999')
            ->assertSee('多背水天數不得大於 999');

        $this->assertSame(0, Judgement::count());
    }

    public function test_judgement_form_validates_input(): void
    {
        Livewire::test(JudgementForm::class, ['mode' => Mode::CREATE->value])
            ->call('calculate')
            ->assertHasErrors(['name' => 'required', 'level' => 'required'])
            ->assertSee('請填寫路線名稱')
            ->set([
                'name' => '玉山', 'normal_day' => 0, 'abnormal_day' => 0, 'level' => 0, 'road' => 0, 'terrain' => 0,
                'plant' => 0, 'energy' => 0,
            ])
            ->call('calculate')
            ->assertHasErrors(['normal_day', 'abnormal_day'])
            ->assertSet('resultLevel', '');
    }

    public function test_judgement_edit_page_loads_and_updates_existing_judgement(): void
    {
        $judgement = $this->createJudgement('玉山主峰');
        $this->actingAs($this->createUser(Role::GUIDE_MEMBER));

        $this->get(route('judgement.edit', $judgement->id))->assertOk();

        Livewire::test(JudgementForm::class, ['mode' => Mode::EDIT->value, 'judgementId' => $judgement->id])
            ->assertSet('name', '玉山主峰')
            ->set('name', '玉山西峰')
            ->call('calculate')
            ->call('submit')
            ->assertRedirect(route('judgement.index'));

        $this->assertSame(['玉山西峰'], Judgement::pluck('name')->all());
    }

    /**
     * Livewire 3 的 wire:model 預設不會立即送出。元件測試直接設定屬性，漏掉修飾詞也會通過，所以檢查樣板。
     */
    public function test_level_filter_and_search_update_without_a_submit_button(): void
    {
        Livewire::test(JudgementPage::class)
            ->assertSeeHtml('wire:model.live="selectedLevel"')
            ->assertSeeHtml('wire:model.change="searchTerm"');
    }
}
