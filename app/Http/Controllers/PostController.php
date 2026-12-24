<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Post;

class PostController extends Controller
{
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
        $this->validateContent($request);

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
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $post = Post::where('id', id)->first();
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $post = Post::Find($id);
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
        $this->validateContent($request);

        $post = Post::find($id);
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
    private function validateContent(Request $request): void
    {
        $request->validate(['content' => 'required|string'], ['content.required' => '請輸入公告內容']);
    }
}
