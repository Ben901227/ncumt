<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Enum;

class UserController extends Controller
{
    protected string $paginationTheme = 'bootstrap';

    /**
     * Display a listing of the resource.
     *
     * @return Application|Factory|View
     */
    public function index(Request $request): View
    {
        $page = $request->input('page', 1);
        $users = User::orderBy('created_at', 'desc')->paginate(10)->appends(['page' => $page]);
        $request->session()->forget('page');
        return view('user.userList', compact('users'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function show($id)
    {
        $user = User::find($id);

        //avoid url attack
        if(!$this->checkUser($id)) {
            return redirect()->route('index');
        }
        return view('user.information', compact('user'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $user = User::findOrFail($id);
        $this->authorize('update', $user);

        return(view('user.edit', compact('user')));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \App\Http\Requests\UpdateUserRequest  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(UpdateUserRequest $request, $id)
    {
        $validated = $request->validated();
        $user = User::findOrFail($id);
        $user->name_zh = $validated['name_zh'];
        $user->name_en = $validated['name_en'];
        $user->nickname = $validated['nickname'] ?? null;
        // if ($user->role) {
        //     $user->role = $request->input('position');
        // }
        $user->phone = $validated['phone'] ?? null;
        $user->email = $validated['email'];
        $user->update();

        return redirect()->back()->with('status','個人資料更新成功');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }

    public function checkUser($id) {
        if ($id != Auth::user()->id) {
            return false;
        }
        else {
            return true;
        }
    }

    public function updateRole(Request $request, int $userId): \Illuminate\Http\RedirectResponse
    {
        $user = User::findOrFail($userId);
        $this->authorize('updateRole', $user);
        $validated = $request->validate(['role' => ['required', new Enum(Role::class)]]);

        $user->role = $validated['role'];
        $user->save();

        $page = $request->input('page', 1);
        return redirect()->route('user.list', ['page' => $page])->with('status', $user->name_zh . '的角色更新成功');
    }
}
