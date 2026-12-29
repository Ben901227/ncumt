<?php

namespace App\Http\Controllers;

use App\Models\Record;
use App\Rules\FitsTextColumn;
use App\Traits\ImageTrait;
use App\Traits\OfficerFormTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;


class RecordController extends Controller
{
    use ImageTrait, OfficerFormTrait;

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $records = Record::orderBy('start_date','desc')->get();
        $category_array = ["中級山", "高山", "溯溪"];
        return view('record.record', compact('records', 'category_array'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if(Auth::check() && Auth::user()->role > 0){
            return view('record.create');
        }

        return redirect()->route('portal.index')->with('status','您並無權限進行此操作，請先登入。');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     * @throws ValidationException
     */
    public function store(Request $request)
    {
        $this->validateRecord($request, 'required');

        $file = $request->image;
        $folder_name = "uploads/images/records";

        $record = New Record();
        $record->name = $request->input('name');
        $record->description = $request->input('description');
        $record->category = $request->input('category');
        $record->start_date = $request->input('start_date');
        $record->end_date = $request->input('end_date');
        $record->image = $this->storeImage($file, $folder_name);
        $record->content = $request->input('CKeditor');
        $record->save();

        return redirect()->route('record.index');

    }

    /**
     * Display the specified resource.
     *
     * @param  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $record = Record::findOrFail($id);
        $category_array = ["中級山", "高山", "溯溪"];
        return view('record.show', ['record' => $record, 'category_array' => $category_array]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $record = Record::findOrFail($id);

        if(Auth::check() && Auth::user()->role > 0){
            return view('record.edit', compact('record'));
        }

        return redirect()->route('portal.index')->with('status','您並無權限進行此操作，請先登入。');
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
        $record = Record::findOrFail($id);

        $this->validateRecord($request, 'nullable');

        $oldImage = $record->image;
        if($request->image) {
            $file = $request->image;
            $folder_name = "uploads/images/records";
            $record->image = $this->storeImage($file, $folder_name);
        }

        $record->name = $request->input('name');
        $record->description = $request->input('description');
        $record->category = $request->input('category');
        $record->start_date = $request->input('start_date');
        $record->end_date = $request->input('end_date');
        $record->content = $request->input('CKeditor');
        $record->update();

        // 確定儲存成功才刪舊圖
        if ($oldImage && $record->image !== $oldImage) {
            File::delete(public_path($oldImage));
        }

        return redirect()->route('record.show', $record->id);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function delete($id)
    {
        $record = Record::findOrFail($id);

        if(Auth::check() && Auth::user()->role > 0){
            File::delete(public_path($record->image));
            $record->delete();
            return redirect()->route('record.index')->with('status','紀錄刪除成功');
        }

        return redirect()->route('portal.index')->with('status','您並無權限進行此操作，請先登入。');
    }

    public function uploadImage(Request $request) {

        $validator = Validator::make($request->all(), ['upload' => $this->imageRules()]);

        // CKEditor 需要 JSON 格式的錯誤，不能用預設的導回上一頁
        if ($validator->fails()) {
            return response()->json([
                'uploaded' => 0,
                'error' => ['message' => '圖片上傳失敗，僅支援 JPG、PNG、GIF、WebP 格式。'],
            ], 422);
        }

        $folder_name = "uploads/images/records";
        // hashName() 產生隨機檔名，副檔名依檔案內容決定，不使用使用者提供的檔名
        $fileName = $request->file('upload')->hashName();
        $request->file('upload')->move(public_path($folder_name), $fileName);

        return response()->json([
            'fileName' => $fileName,
            'uploaded' => 1,
            'url' => asset($folder_name . '/' . $fileName),
        ]);
    }

    private function validateRecord(Request $request, string $imagePresence): void
    {
        $this->validateForm($request, [
            'name'        => 'required|string|max:255',
            'description' => 'required|string',
            'category'    => 'required|in:0,1,2',
            'start_date'  => 'required|date_format:Y-m-d',
            'end_date'    => 'bail|required|date_format:Y-m-d|after_or_equal:start_date',
            'image'       => $this->imageRules($imagePresence),
            'CKeditor'    => ['required', 'string', new FitsTextColumn()],
        ], [
            'name' => '路線名稱', 'description' => '路線簡介', 'category' => '路線類別',
            'start_date' => '出發日期', 'end_date' => '結束日期', 'CKeditor' => '紀錄內容',
        ], [
            'category.required' => '請選擇路線類別',
            'end_date.after_or_equal' => '結束日期需在開始日期之後。',
            'image.required' => '請上傳封面照。',
            'CKeditor.required' => '請填寫紀錄內容。',
        ] + $this->imageMessages());
    }
}
