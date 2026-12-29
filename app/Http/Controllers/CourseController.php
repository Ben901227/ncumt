<?php

namespace App\Http\Controllers;

use App\Mail\Course\CourseRegister;
use App\Models\Course;
use App\Models\CourseRecord;
use App\Rules\FitsTextColumn;
use App\Traits\ImageTrait;
use App\Traits\OfficerFormTrait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

class CourseController extends Controller
{
    use ImageTrait, OfficerFormTrait;

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $courses = Course::whereNotNull('videoURL')->orderBy('start_date','desc')->get();
        return view('course.course', ['courses' => $courses]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('course.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $this->validateCourse($request, 'required');

        $file = $request->image;
        $folder_name = "uploads/images/courses";

        $course = new Course();
        $course->title = $request->input('title');
        $course->description = $request->input('description');
        $course->start_date = $request->input('start_date');
        $course->end_date = $request->input('end_date');
        $course->speaker = $request->input('speaker');
        $course->location = $request->input('location');
        $course->image = $this->storeImage($file, $folder_name);
        if($request->input('videoURL')) {
            $course->videoURL = $request->input('videoURL');
        }
        if($request->input('pptURL')) {
            $course->pptURL = $request->input('pptURL');
        }
        $course->create_user = Auth::user()->id;
        $course->modify_user = Auth::user()->id;

        $course->save();

        return redirect()->route('course.showRegister')->with('status','社課新增成功');

    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function showRegister()
    {

        $courses = Course::where('videoURL', null)
            ->whereDate('start_date', '>=' , now()->toDateString())
            ->orderBy('start_date','asc')
            ->get();


        return view('course.register', compact('courses'));
    }

    public function register($id) {

        $user = auth()->user();

        // 鎖住社課，同時送出兩次時第二次會等第一次寫入後才檢查
        [$course, $courseRecord] = DB::transaction(function () use ($id, $user) {
            $course = Course::lockForUpdate()->findOrFail($id);
            if (CourseRecord::where('course_id', $course->id)->where('user_id', $user->id)->exists()) {
                return [$course, null];
            }

            $courseRecord = new CourseRecord();
            $courseRecord->course_id = $course->id;
            $courseRecord->user_id = $user->id;
            $courseRecord->save();

            return [$course, $courseRecord];
        });

        if (is_null($courseRecord)) {
            return redirect()->back()->with('status', "你已經報名過「{$course->title}」，不需要重複報名");
        }

        $msg = $user->name_zh . '「' . $course->title. '」' . '社課報名完成';

        Mail::to($courseRecord->user->email)
            ->later(now()->addSeconds(5), new CourseRegister($courseRecord));

        return redirect()->back()->with('status', $msg);
    }

    public function showRecord() {
        $courseRecords = CourseRecord::where('user_id', auth()->user()->id)->get();
        return view('course.record', compact('courseRecords'));
    }

    public function showAllRecords($id) {
        $course = Course::findOrFail($id);
        $courseRecords = CourseRecord::where('course_id', $id)->orderBy('created_at', 'asc')->get();
        return view('course.allRecords', compact('course', 'courseRecords'));
    }
    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $course = Course::findOrFail($id);

        return view('course.edit', compact('course'));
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
        $course = Course::findOrFail($id);
        $this->validateCourse($request, 'nullable');

        $oldImage = $course->image;
        if($request->image) {
            $file = $request->image;
            $folder_name = "uploads/images/courses";
            $course->image = $this->storeImage($file, $folder_name);
        }

        $course->title = $request->input('title');
        $course->description = $request->input('description');
        $course->start_date = $request->input('start_date');
        $course->end_date = $request->input('end_date');
        $course->speaker = $request->input('speaker');
        $course->location = $request->input('location');

        if($request->input('videoURL')) {
            $course->videoURL = $request->input('videoURL');
        }
        if($request->input('pptURL')) {
            $course->pptURL = $request->input('pptURL');
        }
        $course->modify_user = Auth::user()->id;
        $course->update();

        // 確定儲存成功才刪舊圖
        if ($oldImage && $course->image !== $oldImage) {
            File::delete(public_path($oldImage));
        }

        return redirect()->route('course.showRegister')->with('status','社課更新成功');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $course = Course::findOrFail($id);

        File::delete(public_path($course->image));
        $course->delete();
        return redirect()->intended(url()->previous())->with('status','社課刪除成功');
    }

    private function validateCourse(Request $request, string $imagePresence): void
    {
        // 連結會直接輸出成 href，不能接受 javascript: 等其他協定
        $link = ['nullable', 'string', 'max:255', 'regex:#^https?://#i'];

        $this->validateForm($request, [
            'title'       => 'required|string|max:50',
            'description' => ['required', 'string', new FitsTextColumn()],
            'start_date'  => ['required', self::DATE_TIME],
            'end_date'    => ['required', self::DATE_TIME],
            'speaker'     => 'required|string|max:255',
            'location'    => 'required|string|max:255',
            'image'       => $this->imageRules($imagePresence),
            'videoURL'    => $link,
            'pptURL'      => $link,
        ], [
            'title' => '社課名稱', 'description' => '社課簡介', 'start_date' => '開始時間', 'end_date' => '結束時間',
            'speaker' => '社課講師', 'location' => '社課地點', 'videoURL' => '連結', 'pptURL' => '連結',
        ], $this->imageMessages() + [
            'videoURL.regex' => '連結需以 http:// 或 https:// 開頭。',
            'pptURL.regex'   => '連結需以 http:// 或 https:// 開頭。',
        ]);
    }
}
