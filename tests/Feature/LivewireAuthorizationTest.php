<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Enums\Role;
use App\Http\Livewire\JudgementComponent\Form;
use App\Http\Livewire\JudgementComponent\Page;
use App\Http\Livewire\RecordComment\RecordCommentReplies;
use App\Http\Livewire\RecordComment\RecordComments;
use App\Models\Judgement;
use App\Models\Record;
use App\Models\RecordComment;
use App\Models\RecordCommentReply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesUsers;
use Tests\TestCase;

class LivewireAuthorizationTest extends TestCase
{
    use RefreshDatabase, CreatesUsers;

    private const JUDGEMENT = [
        'name' => '玉山', 'normal_day' => 1, 'abnormal_day' => 0, 'trip_tag' => 0, 'level' => 1,
        'road' => 1, 'terrain' => 1, 'plant' => 1, 'energy' => 1, 'water' => 0,
    ];

    private function createJudgement(): Judgement
    {
        $judgement = new Judgement();
        $judgement->forceFill(self::JUDGEMENT + ['score' => 10, 'result_level' => 'D'])->save();

        return $judgement;
    }

    private function createComment(User $author): RecordComment
    {
        $record = new Record();
        $record->forceFill([
            'name' => '玉山', 'description' => '簡介', 'category' => 1, 'image' => 'x.png', 'content' => '內容',
            'start_date' => '2026-01-01', 'end_date' => '2026-01-02',
        ])->save();

        return RecordComment::create(['content' => '原評論', 'user_id' => $author->id, 'record_id' => $record->id]);
    }

    private function createReply(User $author): RecordCommentReply
    {
        $comment = $this->createComment($author);

        return RecordCommentReply::create([
            'content' => '原回覆', 'user_id' => $author->id,
            'record_comment_id' => $comment->id, 'record_id' => $comment->record_id,
        ]);
    }

    /** null 代表未登入 */
    private function actAs(?Role $role): void
    {
        if ($role) {
            $this->actingAs($this->createUser($role));
        }
    }

    public static function nonOfficers(): array
    {
        return ['guest' => [null], 'non member' => [Role::NON_MEMBER], 'member' => [Role::MEMBER]];
    }

    /** 網管也不能動別人的評論，與畫面上的按鈕一致 */
    public static function nonAuthors(): array
    {
        return ['guest' => [null], 'other member' => [Role::MEMBER], 'web admin' => [Role::WEB_ADMIN]];
    }

    #[DataProvider('nonOfficers')]
    public function test_non_officer_cannot_delete_judgement(?Role $role): void
    {
        $judgement = $this->createJudgement();
        $this->actAs($role);

        Livewire::test(Page::class)->call('deleteJudgement', $judgement->id)->assertForbidden();

        $this->assertNotNull($judgement->fresh());
    }

    public function test_officer_can_delete_judgement(): void
    {
        $judgement = $this->createJudgement();
        $this->actAs(Role::GUIDE_MEMBER);

        Livewire::test(Page::class)->call('deleteJudgement', $judgement->id);

        $this->assertNull($judgement->fresh());
    }

    #[DataProvider('nonOfficers')]
    public function test_non_officer_cannot_save_judgement(?Role $role): void
    {
        $this->actAs($role);

        Livewire::test(Form::class, ['mode' => Mode::CREATE->value])
            ->set(self::JUDGEMENT)
            ->call('submit')
            ->assertForbidden();

        $this->assertSame(0, Judgement::count());
    }

    public function test_guest_can_still_calculate_score(): void
    {
        Livewire::test(Form::class, ['mode' => Mode::CREATE->value])
            ->set(self::JUDGEMENT)
            ->call('calculate')
            ->assertHasNoErrors()
            ->assertSee('難度等級');
    }

    public function test_officer_can_save_judgement(): void
    {
        $this->actAs(Role::GUIDE_MEMBER);

        Livewire::test(Form::class, ['mode' => Mode::CREATE->value])
            ->set(self::JUDGEMENT)
            ->call('calculate')
            ->call('submit');

        $this->assertSame(1, Judgement::count());
    }

    #[DataProvider('nonAuthors')]
    public function test_non_author_cannot_change_comment(?Role $role): void
    {
        $comment = $this->createComment($this->createUser());
        $this->actAs($role);

        Livewire::test(RecordComments::class, ['recordId' => $comment->record_id])
            ->call('editRecordComment', $comment->id)->assertForbidden();
        Livewire::test(RecordComments::class, ['recordId' => $comment->record_id])
            ->set('editContent', '竄改')
            ->call('saveEditRecordComment', $comment->id)->assertForbidden();
        Livewire::test(RecordComments::class, ['recordId' => $comment->record_id])
            ->call('deleteRecordComment', $comment->id)->assertForbidden();

        $this->assertSame('原評論', $comment->fresh()->content);
    }

    public function test_author_can_edit_and_delete_comment(): void
    {
        $author = $this->createUser();
        $comment = $this->createComment($author);
        $this->actingAs($author);

        $component = Livewire::test(RecordComments::class, ['recordId' => $comment->record_id])
            ->call('editRecordComment', $comment->id)
            ->set('editContent', '新評論')
            ->call('saveEditRecordComment', $comment->id);
        $this->assertSame('新評論', $comment->fresh()->content);

        $component->call('deleteRecordComment', $comment->id);
        $this->assertNull($comment->fresh());
    }

    public function test_guest_cannot_create_comment_or_reply(): void
    {
        $comment = $this->createComment($this->createUser());

        Livewire::test(RecordComments::class, ['recordId' => $comment->record_id])
            ->set('content', '匿名')->call('createRecordComment')->assertForbidden();
        Livewire::test(RecordCommentReplies::class, ['recordCommentId' => $comment->id, 'replyCount' => 0])
            ->set('content', '匿名')->call('createRecordCommentReply')->assertForbidden();
    }

    #[DataProvider('nonAuthors')]
    public function test_non_author_cannot_change_reply(?Role $role): void
    {
        $reply = $this->createReply($this->createUser());
        $params = ['recordCommentId' => $reply->record_comment_id, 'replyCount' => 1];
        $this->actAs($role);

        Livewire::test(RecordCommentReplies::class, $params)
            ->call('editRecordCommentReply', $reply->id)->assertForbidden();
        Livewire::test(RecordCommentReplies::class, $params)
            ->set('editContent', '竄改')
            ->call('saveEditRecordCommentReply', $reply->id)->assertForbidden();
        Livewire::test(RecordCommentReplies::class, $params)
            ->call('deleteRecordCommentReply', $reply->id)->assertForbidden();

        $this->assertSame('原回覆', $reply->fresh()->content);
    }

    public function test_author_can_edit_and_delete_reply(): void
    {
        $author = $this->createUser();
        $reply = $this->createReply($author);
        $this->actingAs($author);

        $component = Livewire::test(RecordCommentReplies::class, ['recordCommentId' => $reply->record_comment_id, 'replyCount' => 1])
            ->call('toggleReplies', $reply->record_comment_id)
            ->call('editRecordCommentReply', $reply->id)
            ->set('editContent', '新回覆')
            ->call('saveEditRecordCommentReply', $reply->id);
        $this->assertSame('新回覆', $reply->fresh()->content);

        $component->call('deleteRecordCommentReply', $reply->id);
        $this->assertNull($reply->fresh());
    }
}
