<?php

namespace App\Http\Controllers;

use App\Models\NewsSummary;
use App\Models\SearchSession;

class DashboardController extends Controller
{
    /**
     * Display the news summary dashboard.
     */
    public function index()
    {
        $summaries = NewsSummary::withCount('references')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        // Searches still running: shown as dimmed rows that link back to the
        // loading page so the user can watch progress or cancel.
        $processingSessions = SearchSession::query()
            ->whereIn('status', ['pending', 'processing'])
            ->whereNull('cancelled_at')
            ->orderByDesc('id')
            ->get();

        $totalCount = $summaries->count();

        return view('dashboard', compact('summaries', 'totalCount', 'processingSessions'));
    }
}
