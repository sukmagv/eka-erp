<?php
namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/** Sections whose models/tables exist but whose UI is a later build session. */
class PlaceholderController extends Controller
{
    public function __invoke(string $section): Response
    {
        $sections = [
            'purchase-orders' => ['Purchase Orders', 'Sessions 6–7 — create PO, confirm = stock in'],
            'sales-orders' => ['Sales Orders', 'Sessions 8–9 — create SO, confirm = stock out, block overselling'],
            'invoices' => ['Invoices', 'Session 10 — invoices from sales orders + payments'],
        ];

        abort_unless(isset($sections[$section]), 404);
        [$title, $session] = $sections[$section];

        return Inertia::render('placeholder', ['title' => $title, 'session' => $session]);
    }
}
