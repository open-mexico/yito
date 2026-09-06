<?php

namespace App\Http\Controllers;

use App\Enums\TreeStatus;
use App\Http\Resources\TreeResource;
use App\Models\Tree;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $statusCounts = Tree::query()
            ->where('user_id', auth()->id())
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $trees = Tree::query()
            ->where('user_id', auth()->id())
            ->latest()
            ->limit(5)
            ->get();

        return Inertia::render('Dashboard', [
            'dashboardStats' => [
                'total' => $statusCounts->sum(),
                'healthy' => $statusCounts->get(TreeStatus::Healthy->value, 0),
                'pruned' => $statusCounts->get(TreeStatus::Pruned->value, 0),
                'cutDown' => $statusCounts->get(TreeStatus::CutDown->value, 0),
            ],
            'recentTrees' => TreeResource::collection($trees),
        ]);
    }
}
