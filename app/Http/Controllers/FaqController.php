<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Faq;
use App\Traits\OfficerFormTrait;

class FaqController extends Controller
{
    use OfficerFormTrait;

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $faqs = Faq::orderBy('created_at','desc')->get();
        return view('faq.faq', compact('faqs'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('faq.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $this->validateFaq($request);

        $faq = new Faq();
        $faq->question = $request->input('question');
        $faq->answer = $request->input('answer');

        $faq->save();

        return redirect()->route('faq.index')->with('status','Faq 建立成功');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $faq = Faq::findOrFail($id);

        return view('faq.edit', compact('faq'));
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
        $faq = Faq::findOrFail($id);
        $this->validateFaq($request);

        $faq->question = $request->input('question');
        $faq->answer = $request->input('answer');

        $faq->update();
        
        return redirect()->route('faq.index')->with('status','Faq 更新成功');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $faq = Faq::findOrFail($id);
        $faq->delete();
        
        return redirect()->route('faq.index')->with('status','Faq 刪除成功');
    }

    private function validateFaq(Request $request): void
    {
        $this->validateForm($request, [
            'question' => 'required|string|max:255',
            'answer'   => 'required|string',
        ], ['question' => '問題', 'answer' => '答案']);
    }
}
