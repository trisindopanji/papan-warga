<?php

namespace App\Http\Controllers;

use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CommunityProfileController extends Controller
{
    private function community(Request $request): object
    {
        $cid = StaffAccess::community($request->user(), 'settings');

        return DB::table('communities')->where('id', $cid)->first() ?? abort(404);
    }

    public function edit(Request $request)
    {
        return view('community.profile', ['community' => $this->community($request)]);
    }

    public function update(Request $request)
    {
        $community = $this->community($request);
        $data = $request->validate([
            'name' => ['bail', 'required', 'string', 'max:120'],
            'rt_number' => ['bail', 'nullable', 'string', 'regex:/^[0-9]{1,3}$/D'],
            'rw_number' => ['bail', 'nullable', 'string', 'regex:/^[0-9]{1,3}$/D'],
            'village' => ['bail', 'nullable', 'string', 'max:100'],
            'district' => ['bail', 'nullable', 'string', 'max:100'],
            'city' => ['bail', 'nullable', 'string', 'max:100'],
            'province' => ['bail', 'nullable', 'string', 'max:100'],
            'office_contact' => ['bail', 'nullable', 'string', 'max:32', 'regex:/^\+?[0-9][0-9 ()-]{5,30}$/D'],
            'contact_visible' => ['sometimes', 'accepted'],
        ], [
            'rt_number.regex' => 'Nomor RT harus berupa 1–3 angka.',
            'rw_number.regex' => 'Nomor RW harus berupa 1–3 angka.',
            'office_contact.regex' => 'Gunakan nomor telepon resmi pengurus.',
        ]);
        foreach (['rt_number', 'rw_number'] as $number) {
            if (isset($data[$number])) {
                $data[$number] = str_pad($data[$number], 3, '0', STR_PAD_LEFT);
            }
        }
        $data['contact_visible'] = ! empty($data['office_contact']) && $request->boolean('contact_visible');
        DB::table('communities')->where('id', $community->id)->update($data + ['updated_at' => now()]);

        return redirect()->route('community.profile')->with('success', 'Identitas RT/RW diperbarui.');
    }
}
