<?php

namespace App\Http\Livewire\RecordComment;

use App\Models\RecordComment;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class RecordComments extends Component
{
    public $content;

    public $editContent;

    public $recordId;

    public $successMessage;

    public $recordComments;

    public $selectedRecordCommentId;

    public function mount($recordId)
    {
        $this->loadComments($recordId);
    }

    private function loadComments($recordId): void
    {
        $this->recordComments = RecordComment::where('record_id', $recordId)->orderBy('created_at', 'asc')->get();
    }

    public function render()
    {
        return view('livewire/recordComment/record-comments');
    }

    /**
     * 取得評論並確認為本人所寫，Livewire 方法可被任何人直接呼叫，不能只靠畫面隱藏按鈕
     * 評論已在其他地方被刪除時回傳 null，並更新畫面
     */
    private function findOwnComment($recordCommentId): ?RecordComment
    {
        abort_unless(Auth::check(), 403);
        $recordComment = RecordComment::find($recordCommentId);
        if (is_null($recordComment)) {
            $this->successMessage = null;
            $this->selectedRecordCommentId = null;
            $this->loadComments($this->recordId);
            $this->addError('content', '這則評論已經被刪除。');

            return null;
        }
        abort_unless((int) $recordComment->user_id === Auth::id(), 403);

        return $recordComment;
    }

    public function createRecordComment()
    {
        abort_unless(Auth::check(), 403);

        $this->validate([
            'content' => 'required|max:200',
        ], [
            'content.required' => '評論內容不能為空。',
            'content.max' => '評論內容不能超過 200 字。',
        ]);

        // 新增一筆評論並存入 record_comment
        $newRecordComment = RecordComment::create([
            'content' => $this->content,
            'user_id' => Auth::id(),
            'record_id' => $this->recordId,
        ]);

        $this->recordComments->prepend($newRecordComment);
        $this->recordComments = $this->recordComments->sortBy('created_at');

        $this->reset(['content']);
        $this->successMessage = '成功發送評論！';
    }

    public function editRecordComment($recordCommentId)
    {
        $recordComment = $this->findOwnComment($recordCommentId);
        if (is_null($recordComment)) {
            return;
        }
        $this->successMessage = null;
        $this->selectedRecordCommentId = $recordCommentId;
        $this->editContent = $recordComment->content;
    }

    public function saveEditRecordComment($recordCommentId)
    {
        $this->validate([
            'editContent' => 'required|max:200',
        ], [
            'editContent.required' => '評論內容不能為空。',
            'editContent.max' => '評論內容不能超過 200 字。',
        ]);

        $recordComment = $this->findOwnComment($recordCommentId);
        if (is_null($recordComment)) {
            return;
        }
        $recordComment->content = $this->editContent;
        $recordComment->update();
        $this->selectedRecordCommentId = null;
        $this->loadComments($recordComment->record_id);
    }

    public function deleteRecordComment($recordCommentId)
    {
        $comment = $this->findOwnComment($recordCommentId);
        if (is_null($comment)) {
            return;
        }
        $comment->delete();

        $this->recordComments = $this->recordComments->except($recordCommentId);
        $this->successMessage = '成功刪除評論！';
    }
}
