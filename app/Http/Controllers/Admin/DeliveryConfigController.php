<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliveryConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DeliveryConfigController extends Controller
{
    public function edit()
    {
        $config = DeliveryConfig::current();

        return view('admin.delivery-config.edit', compact('config'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'delivery_days' => 'required|array|min:1',
            'delivery_days.*' => 'integer|between:0,6',
            'lead_days' => 'required|integer|min:0|max:30',
            'late_direction' => 'required|in:before,after',
            'manual_pause' => 'sometimes|boolean',
            'pickup_only_during_pause' => 'sometimes|boolean',
            'manual_pause_until' => 'nullable|date',
            'scheduled_pause_starts_at' => 'nullable|required_with:scheduled_pause_ends_at|date',
            'scheduled_pause_ends_at' => 'nullable|required_with:scheduled_pause_starts_at|date|after:scheduled_pause_starts_at',
            'pause_message' => 'required|string|max:500',
        ]);

        if ($request->boolean('manual_pause') && ! empty($validated['manual_pause_until'])
            && Carbon::parse($validated['manual_pause_until'])->lte(now())) {
            return back()->withErrors(['manual_pause_until' => 'A retomada automática deve estar no futuro.'])->withInput();
        }

        DeliveryConfig::current()->update([
            'delivery_days' => $validated['delivery_days'],
            'lead_days' => $validated['lead_days'],
            'late_direction' => $validated['late_direction'],
            'manual_pause' => $request->boolean('manual_pause'),
            'pickup_only_during_pause' => $request->boolean('pickup_only_during_pause'),
            'manual_pause_until' => $request->boolean('manual_pause') ? ($validated['manual_pause_until'] ?? null) : null,
            'scheduled_pause_starts_at' => $validated['scheduled_pause_starts_at'] ?? null,
            'scheduled_pause_ends_at' => $validated['scheduled_pause_ends_at'] ?? null,
            'pause_message' => $validated['pause_message'],
        ]);

        return back()->with('success', 'Configurações de entrega salvas com sucesso!');
    }
}
