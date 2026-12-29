<?php

namespace App\Http\Livewire\RecordComment;

use App\Models\RecordComment;
use App\Models\RecordCommentReply;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class RecordCommentReplies extends Component
{
    public $recordCommentId;
    public $recordCommentReplies = [];
    public $isToggleReplies = false;

    public $content;

    public $editContent;

    public $successMessage;

    public $replyCount;

    public $selectedRecordCommentReplyId;

    public function render()
    {
        return view('livewire/recordComment/record-comment-replies');
    }

    private function loadReplies(): void
    {
        $this->recordCommentReplies = RecordCommentReply::where('record_comment_id', $this->recordCommentId)
            ->orderBy('created_at', 'asc')
            ->get();
        $this->replyCount = $this->recordCommentReplies->count();
    }

    public function toggleReplies($recordCommentId)
    {
        $this->successMessage = null;
        $this->isToggleReplies = !$this->isToggleReplies;
        if ($this->isToggleReplies) {
            $this->recordCommentReplies = RecordCommentReply::where('record_comment_id', $recordCommentId)
                ->orderBy('created_at', 'asc')
                ->get();
        } else {
            $this->recordCommentReplies = [];
        }
    }

    /**
     * 取得回覆並確認為本人所寫，Livewire 方法可被任何人直接呼叫，不能只靠畫面隱藏按鈕
     * 回覆已在其他地方被刪除時回傳 null，並更新畫面
     */
    private function findOwnReply($recordCommentReplyId): ?RecordCommentReply
    {
        abort_unless(Auth::check(), 403);
        $recordCommentReply = RecordCommentReply::find($recordCommentReplyId);
        if (is_null($recordCommentReply)) {
            $this->successMessage = null;
            $this->selectedRecordCommentReplyId = null;
            $this->loadReplies();
            $this->addError('content', '這則回覆已經被刪除。');

            return null;
        }
        abort_unless((int) $recordCommentReply->user_id === Auth::id(), 403);

        return $recordCommentReply;
    }

    public function createRecordCommentReply()
    {
        abort_unless(Auth::check(), 403);

        $this->validate([
            'content' => 'required|max:200',
        ], [
            'content.required' => '回覆內容不能為空。',
            'content.max' => '回覆內容不能超過 200 字。',
        ]);

        $recordComment = RecordComment::find($this->recordCommentId);
        if (is_null($recordComment)) {
            $this->successMessage = null;
            $this->addError('content', '這則評論已經被刪除，無法回覆。');

            return;
        }

        // Save comment to database
        $newReply = RecordCommentReply::create([
            'content' => $this->content,
            'user_id' => Auth::id(),
            'record_comment_id' => $this->recordCommentId,
            'record_id' => $recordComment->record_id,
        ]);
        if (!empty($this->recordCommentReplies)) {
            $this->recordCommentReplies->prepend($newReply);
            $this->recordCommentReplies = $this->recordCommentReplies->sortBy('created_at');
        } else {
            $this->toggleReplies($this->recordCommentId);
        }
        // Clear input fields
        $this->reset(['content']);
        $this->replyCount = $this->replyCount + 1;
        $this->successMessage = '成功發送回覆！';
    }

    public function editRecordCommentReply($recordCommentReplyId)
    {
        $recordCommentReply = $this->findOwnReply($recordCommentReplyId);
        if (is_null($recordCommentReply)) {
            return;
        }
        $this->successMessage = null;
        $this->selectedRecordCommentReplyId = $recordCommentReplyId;
        $this->editContent = $recordCommentReply->content;
    }

    public function saveEditRecordCommentReply($recordCommentReplyId)
    {
        $this->validate([
            'editContent' => 'required|max:200',
        ], [
            'editContent.required' => '回覆內容不能為空。',
            'editContent.max' => '回覆內容不能超過 200 字。',
        ]);

        $recordCommentReply = $this->findOwnReply($recordCommentReplyId);
        if (is_null($recordCommentReply)) {
            return;
        }
        $recordCommentReply->content = $this->editContent;
        $recordCommentReply->update();
        $this->selectedRecordCommentReplyId = null;
        $this->loadReplies();
    }

    public function deleteRecordCommentReply($recordCommentReplyId)
    {
        $recordCommentReply = $this->findOwnReply($recordCommentReplyId);
        if (is_null($recordCommentReply)) {
            return;
        }
        $recordCommentReply->delete();

        $this->recordCommentReplies = $this->recordCommentReplies->except($recordCommentReplyId);
        $this->replyCount = RecordComment::findOrFail($this->recordCommentId)->replies->count();
        $this->successMessage = '成功刪除回覆！';
    }
}
