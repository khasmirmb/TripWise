<?php

namespace App\Http\Controllers;

class HomeController extends Controller
{
    /**
     * Back-office dashboard for every role. The numbers are loaded (and kept live) by the Dashboard Livewire component.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function adminHome()
    {
        return view('admin.index');
    }
}
