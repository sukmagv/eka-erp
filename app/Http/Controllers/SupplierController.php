<?php
namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Support\CsvExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $suppliers = $this->filteredQuery($search)
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('suppliers/index', [
            'suppliers' => $suppliers,
            'filters' => ['search' => $search],
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
    }

    /** CSV export of the filtered list. Read-only, so viewer may export too. */
    public function export(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        return CsvExport::download(
            'suppliers',
            ['Name', 'Email', 'Phone', 'Address', 'Purchase orders'],
            $this->filteredQuery($search),
            fn (Supplier $c) => [$c->name, $c->email, $c->phone, $c->address, $c->purchase_orders_count],
        );
    }

    private function filteredQuery(string $search): Builder
    {
        return Supplier::query()
            ->withCount('purchaseOrders')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->orderBy('name');
    }

    public function create(): Response
    {
        return Inertia::render('suppliers/create');
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = Supplier::create($this->validateSupplier($request));

        return redirect()->route('suppliers.index')->with('success', "Supplier {$supplier->name} created.");
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('suppliers/edit', [
            'supplier' => $supplier,
        ]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validateSupplier($request));

        return redirect()->route('suppliers.index')->with('success', "Supplier {$supplier->name} updated.");
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $orders = $supplier->purchaseOrders()->count();
        if ($orders > 0) {
            return redirect()->route('suppliers.index')->with(
                'error',
                "Cannot delete {$supplier->name}: it has {$orders} purchase order(s). Delete or reassign those orders first."
            );
        }

        $name = $supplier->name;
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('success', "Supplier {$name} deleted.");
    }

    private function validateSupplier(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
