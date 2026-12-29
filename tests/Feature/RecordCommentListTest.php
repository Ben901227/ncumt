<?php

namespace Tests\Feature;

use App\Http\Livewire\RecordComment\RecordCommentReplies;
use App\Http\Livewire\RecordComment\RecordComments;
use App\Models\Record;
use App\Models\RecordComment;
use App\Models\RecordCommentReply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** @return array{Record, RecordComment} */
    private function createComment(int $userId): array
    {
        $record = new Record();
        $record->forceFill([
            'name' => '玉山', 'description' => '簡介', 'category' => 1, 'image' => 'x.png', 'content' => '內容',
            'start_date' => '2026-01-01', 'end_date' => '2026-01-02',
        ])->save();

        return [$record, RecordComment::create(['content' => '第一則', 'user_id' => $userId, 'record_id' => $record->id])];
    }

    /** 回覆元件重建會清掉打到一半的回覆，也會重複顯示評論的錯誤訊息 */
    public function test_reply_boxes_are_not_rebuilt_when_the_comment_form_updates(): void
    {
        $this->actingAs($user = $this->createUser());
        [$record, $comment] = $this->createComment($user->id);

        $component = Livewire::test(RecordComments::class, ['recordId' => $record->id]);
        $replyBox = $this->replyBoxIds($component->html());

        $this->travel(5)->seconds();
        $component->call('createRecordComment')->assertHasErrors('content');
        $this->assertSame(1, substr_count($component->html(), '評論內容不能為空。'));
        $this->assertSame($replyBox, $this->replyBoxIds($component->html()));

        $component->call('editRecordComment', $comment->id);
        $this->assertSame($replyBox, $this->replyBoxIds($component->html()));
    }

    /** @return array<string, array{string}> */
    public static function commentActions(): array
    {
        return ['edit' => ['editRecordComment'], 'save' => ['saveEditRecordComment'], 'delete' => ['deleteRecordComment']];
    }

    /** 在另一個分頁刪掉後，這個分頁還看得到按鈕 */
    #[DataProvider('commentActions')]
    public function test_acting_on_a_deleted_comment_explains_and_removes_it(string $action): void
    {
        $this->actingAs($user = $this->createUser());
        [$record, $comment] = $this->createComment($user->id);
        $component = Livewire::test(RecordComments::class, ['recordId' => $record->id])->set('editContent', '改過的內容');
        $comment->delete();

        $component->call($action, $comment->id)
            ->assertOk()
            ->assertSee('這則評論已經被刪除。')
            ->assertDontSee('第一則');
    }

    /** @return array<string, array{string}> */
    public static function replyActions(): array
    {
        return ['edit' => ['editRecordCommentReply'], 'save' => ['saveEditRecordCommentReply'], 'delete' => ['deleteRecordCommentReply']];
    }

    #[DataProvider('replyActions')]
    public function test_acting_on_a_deleted_reply_explains_and_removes_it(string $action): void
    {
        $this->actingAs($user = $this->createUser());
        [$record, $comment] = $this->createComment($user->id);
        $reply = RecordCommentReply::create([
            'content' => '我的回覆', 'user_id' => $user->id, 'record_comment_id' => $comment->id, 'record_id' => $record->id,
        ]);
        $component = Livewire::test(RecordCommentReplies::class, ['recordCommentId' => $comment->id, 'replyCount' => 1])
            ->call('toggleReplies', $comment->id)
            ->assertSee('我的回覆')
            ->set('editContent', '改過的內容');
        $reply->delete();

        $component->call($action, $reply->id)
            ->assertOk()
            ->assertSee('這則回覆已經被刪除。')
            ->assertDontSee('我的回覆');
    }

    public function test_replying_to_a_deleted_comment_explains_why(): void
    {
        $this->actingAs($user = $this->createUser());
        [, $comment] = $this->createComment($user->id);
        $component = Livewire::test(RecordCommentReplies::class, ['recordCommentId' => $comment->id, 'replyCount' => 0]);
        $comment->delete();

        $component->set('content', '我的回覆')
            ->call('createRecordCommentReply')
            ->assertOk()
            ->assertSee('這則評論已經被刪除，無法回覆。');
        $this->assertSame(0, RecordCommentReply::count());
    }

    /** 不同的 wire:id 數量，扣掉評論元件自己 */
    private function countReplyBoxes(string $html): int
    {
        return count($this->replyBoxIds($html));
    }

    /** @return string[] */
    private function replyBoxIds(string $html): array
    {
        preg_match_all('/wire:id="([^"]+)"/', $html, $matches);

        return array_slice(array_values(array_unique($matches[1])), 1);
    }
}
