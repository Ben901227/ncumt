<?php

namespace Tests\Feature;

use App\Http\Livewire\RecordComment\RecordComments;
use App\Models\Record;
use App\Models\RecordComment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\CreatesUsers;
use Tests\TestCase;

class RecordCommentListTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    /** 每則評論各有一個回覆元件。key 重複時，Livewire 3 更新畫面後會只剩一個 */
    public function test_every_comment_keeps_its_reply_box_after_an_update(): void
    {
        $this->actingAs($user = $this->createUser());
        $record = new Record();
        $record->forceFill([
            'name' => '玉山', 'description' => '簡介', 'category' => 1, 'image' => 'x.png', 'content' => '內容',
            'start_date' => '2026-01-01', 'end_date' => '2026-01-02',
        ])->save();
        foreach (['第一則', '第二則'] as $content) {
            RecordComment::create(['content' => $content, 'user_id' => $user->id, 'record_id' => $record->id]);
        }

        $component = Livewire::test(RecordComments::class, ['recordId' => $record->id]);
        $this->assertSame(2, $this->countReplyBoxes($component->html()));

        $component->set('content', '第三則')->call('createRecordComment');
        $this->assertSame(3, $this->countReplyBoxes($component->html()));

        $component->call('editRecordComment', RecordComment::first()->id)
            ->set('editContent', '改過的第一則')
            ->call('saveEditRecordComment', RecordComment::first()->id);
        $this->assertSame(3, $this->countReplyBoxes($component->html()));
    }

    /** 不同的 wire:id 數量，扣掉評論元件自己 */
    private function countReplyBoxes(string $html): int
    {
        preg_match_all('/wire:id="([^"]+)"/', $html, $matches);

        return count(array_unique($matches[1])) - 1;
    }
}
