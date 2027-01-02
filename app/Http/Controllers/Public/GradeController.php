<?php

namespace App\Http\Controllers\public;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Grade;
use Illuminate\Http\JsonResponse;

class GradeController extends Controller
{
    // GET api/grades
    public function index(): JsonResponse
    {
        $grades = Grade::query()
            ->orderBy('id')
            ->get(['id', 'title', 'slug', 'description']);

        return response()->json($grades);
    }


}
