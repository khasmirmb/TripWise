<?php

namespace App\Http\Controllers;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function index()
    {
        return view('home');
    }

    /**
     * Admin dashboard. The numbers are loaded (and kept live) by the Dashboard Livewire component.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function adminHome()
    {
        return view('admin.index');
    }

    /**
     * Staff dashboard: the same view, the component scopes itself to the signed-in role.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function staffHome()
    {
        return view('admin.index');
    }

    /**
     * Staff schedule list (the staff home page before the dashboard existed); the rows come from a Livewire table.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function staffSchedules()
    {
        return view('staff.schedules.schedule');
    }

}
