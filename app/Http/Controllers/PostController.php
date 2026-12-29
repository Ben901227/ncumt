<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Post;
use App\Rules\FitsTextColumn;
use App\Traits\OfficerFormTrait;

class PostController extends Controller
{
    use OfficerFormTrait;

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $posts = Post::where('expired_at', '>', now()) 
        ->orderBy('pin', 'DESC')
        ->orderBy('created_at', 'DESC')
        ->get();

        return $posts;
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('post.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $this->validatePost($request);

        $post = new Post();
        $post->user_id = Auth::user()->id;
        $post->type = $request->input('type');
        $post->pin = $request->input('pin');
        $post->title = $request->input('title');
        $post->content = $request->input('content');
        $post->expired_at = $request->input('expired_at');
        $post->save();

        return redirect()->route('index');
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $post = Post::findOrFail($id);
        return view('post.edit', compact('post'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $post = Post::findOrFail($id);
        $this->validatePost($request);

        $post->user_id = Auth::user()->id;
        $post->type = $request->input('type');
        $post->pin = $request->input('pin');
        $post->title = $request->input('title');
        $post->content = $request->input('content');
        $post->expired_at = $request->input('expired_at');
        $post->update();

        return redirect()->route('index');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $post = Post::findOrFail($id);
        $post->delete();
        return redirect()->route('index')->with('status','公告刪除成功');
    }

    /**
     * 內文欄位被 CKEditor 隱藏，瀏覽器的 required 會擋住送出又無法顯示提示，所以在後端檢查
     */
    private function validatePost(Request $request): void
    {
        $this->validateForm($request, [
            'title'      => 'required|string|max:50',
            'type'       => 'required|in:0,1,2',
            'pin'        => 'required|in:0,1',
            'expired_at' => ['required', self::DATE_TIME],
            'content'    => ['required', 'string', new FitsTextColumn()],
        ], ['title' => '公告標題', 'type' => '公告類別', 'pin' => '是否置頂', 'expired_at' => '過期時間', 'content' => '公告內容'], [
            'type.required' => '請選擇公告類別',
            'pin.required'  => '請選擇是否置頂',
        ]);
    }
}
