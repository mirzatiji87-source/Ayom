<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class EducationController extends Controller
{
    /**
     * Kuis anti-penipuan dasar untuk remaja (semua paket).
     */
    public function quiz(): Response
    {
        return Inertia::render('Remaja/KuisAntiPenipuan');
    }

    /** Latihan chat penipuan interaktif untuk remaja. */
    public function simulation(): Response
    {
        return Inertia::render('Remaja/SimulasiPenipuan');
    }
}
