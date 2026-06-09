<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Support\SecurityEventLogger;
use App\Support\SecurityAlertService;
use App\Enums\UserRole;
use Illuminate\Http\Request;

class CompanyAdminController extends Controller
{
    public function __construct(private readonly SecurityEventLogger $securityEventLogger, private readonly SecurityAlertService $securityAlertService)
    {
    }

    public function index()
    {
        $companies = Company::with('createdBy')->orderBy('name')->paginate(20);

        return view('companies.index', compact('companies'));
    }

    public function create()
    {
        $services = \App\Models\Service::where('active', true)->orderBy('name')->pluck('name')->toArray();

        if (empty($services)) {
            $services = config('companies.services', []);
        }

        return view('companies.create', compact('services'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:191',
            'service' => 'nullable|string|max:191',
            'contact_email' => 'nullable|email|max:191',
            'services' => 'nullable|array',
            'services.*' => 'string|max:191',
            'new_service' => 'nullable|string|max:191',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'contract_start' => 'nullable|date',
            'contract_end' => 'nullable|date',
            'tier' => 'nullable|string|max:50',
            'notes' => 'nullable|string',
        ]);

        $services = $data['services'] ?? [];
        if (! empty($data['new_service'])) {
            $services[] = $data['new_service'];
        }

        $data['services'] = array_values(array_filter(array_map('trim', $services)));
        $data['created_by'] = $request->user()?->getAuthIdentifier();

        // Prevent duplicate registrations: check by name or contact email
        $existsQuery = Company::query()->where('name', $data['name']);
        if (! empty($data['contact_email'])) {
            $existsQuery = $existsQuery->orWhere('contact_email', $data['contact_email']);
        }

        if ($existsQuery->exists()) {
            $this->securityEventLogger->log(
                'company_registration_duplicate_attempt',
                'medium',
                $request->user()?->getAuthIdentifier(),
                $request->ip(),
                $request->path(),
                $request->method(),
                ['name' => $data['name'], 'contact_email' => $data['contact_email']]
            );

            return redirect()->back()->withErrors(['name' => 'Empresa ya registrada o email de contacto en uso']);
        }

        // Create company but mark inactive until manual review
        $data['active'] = false;
        $company = Company::create($data);

        // Log and notify admins/analysts for manual review
        $this->securityEventLogger->log(
            'company_registration_requested',
            'medium',
            $request->user()?->getAuthIdentifier(),
            $request->ip(),
            $request->path(),
            $request->method(),
            ['company_id' => $company->id, 'name' => $company->name]
        );

        try {
            $this->securityAlertService->notify(
                $request,
                'company_registration_requested',
                'medium',
                'Nueva empresa registrada (pendiente revisión)',
                "Se ha solicitado el registro de la empresa {$company->name}",
                "/companies/{$company->id}",
                [UserRole::Admin->value, UserRole::Analyst->value],
                $request->user()?->getAuthIdentifier(),
                ['company_id' => $company->id]
            );
        } catch (\Throwable) {
            // no-op
        }

        return redirect()->route('companies.index')->with('success', 'Empresa creada y pendiente de revisión');
    }

    public function show(Company $company)
    {
        return view('companies.show', compact('company'));
    }

    public function approve(Company $company, Request $request)
    {
        $company->update(['active' => true]);

        $this->securityEventLogger->log(
            'company_approved',
            'low',
            $request->user()?->getAuthIdentifier(),
            $request->ip(),
            $request->path(),
            $request->method(),
            ['company_id' => $company->id]
        );

        return redirect()->route('companies.show', $company)->with('success', 'Empresa activada');
    }
}
