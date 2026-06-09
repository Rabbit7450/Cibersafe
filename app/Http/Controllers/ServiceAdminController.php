<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Http\Request;

class ServiceAdminController extends Controller
{
    public function index()
    {
        $services = Service::orderBy('name')->paginate(30);

        return view('services.index', compact('services'));
    }

    public function create()
    {
        return view('services.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:191|unique:services,name',
            'description' => 'nullable|string',
            'active' => 'nullable|boolean',
        ]);

        $data['slug'] = 
            isset($data['name']) ? str()->slug($data['name']) : null;
        $data['created_by'] = $request->user()?->getAuthIdentifier();
        $data['active'] = $request->has('active');

        Service::create($data);

        return redirect()->route('services.index')->with('success', 'Servicio creado');
    }

    public function edit(Service $service)
    {
        return view('services.edit', compact('service'));
    }

    public function update(Request $request, Service $service)
    {
        $data = $request->validate([
            'name' => 'required|string|max:191|unique:services,name,' . $service->id,
            'description' => 'nullable|string',
            'active' => 'nullable|boolean',
        ]);

        $data['slug'] = str()->slug($data['name']);
        $data['active'] = $request->has('active');

        $service->update($data);

        return redirect()->route('services.index')->with('success', 'Servicio actualizado');
    }

    public function destroy(Service $service)
    {
        $service->delete();

        return redirect()->route('services.index')->with('success', 'Servicio eliminado');
    }

    public function toggle(Service $service)
    {
        $service->active = ! $service->active;
        $service->save();

        return redirect()->route('services.index');
    }
}
