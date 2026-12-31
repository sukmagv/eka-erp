<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Support\CsvExport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $customers = $this->filteredQuery($search)
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('customers/index', [
            'customers' => $customers,
            'filters' => ['search' => $search],
            'canWrite' => $request->user()->role !== 'viewer',
        ]);
    }

    /** CSV export of the filtered list. Read-only, so viewer may export too. */
    public function export(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        return CsvExport::download(
            'customers',
            ['Name', 'Email', 'Phone', 'Address', 'Sales orders'],
            $this->filteredQuery($search),
            fn (Customer $c) => [$c->name, $c->email, $c->phone, $c->address, $c->sales_orders_count],
        );
    }

    private function filteredQuery(string $search): Builder
    {
        return Customer::query()
            ->withCount('salesOrders')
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
        return Inertia::render('customers/create');
    }

    public function store(Request $request): RedirectResponse
    {
        $customer = Customer::create($this->validateCustomer($request));

        return redirect()->route('customers.index')->with('success', "Customer {$customer->name} created.");
    }

    public function edit(Customer $customer): Response
    {
        return Inertia::render('customers/edit', [
            'customer' => $customer,
        ]);
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        $customer->update($this->validateCustomer($request));

        return redirect()->route('customers.index')->with('success', "Customer {$customer->name} updated.");
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $orders = $customer->salesOrders()->count();
        if ($orders > 0) {
            return redirect()->route('customers.index')->with(
                'error',
                "Cannot delete {$customer->name}: it has {$orders} sales order(s). Delete or reassign those orders first."
            );
        }

        $name = $customer->name;
        $customer->delete();

        return redirect()->route('customers.index')->with('success', "Customer {$name} deleted.");
    }

    private function validateCustomer(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
