<?php

namespace App\Http\Controllers;

use App\Models\StockInquiry;
use App\Models\StockMovement;
use Illuminate\View\View;

class InquiryController extends Controller
{
    public function index(): View
    {
        $inquiries = StockInquiry::latest()->paginate(20);
        $movements = StockMovement::with('product')->latest()->limit(20)->get();

        return view('inquiries.index', compact('inquiries', 'movements'));
    }
}
