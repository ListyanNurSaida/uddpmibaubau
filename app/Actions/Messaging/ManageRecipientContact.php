<?php

namespace App\Actions\Messaging;

use App\Models\BloodRequest;
use App\Models\RecipientContact;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Messaging\PhoneNumber;
use Illuminate\Validation\ValidationException;

class ManageRecipientContact
{
    public function __construct(protected AuditLogger $auditLogger) {}

    /**
     * Kontak dicatat oleh petugas yang memverifikasinya; nomor disimpan terenkripsi.
     *
     * @param  array{name: string, relation: string, phone: string, legal_basis: string, legal_basis_note?: string|null, verification_method: string}  $data
     */
    public function register(BloodRequest $request, array $data, User $actor): RecipientContact
    {
        $phone = PhoneNumber::international($data['phone']);

        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => 'Nomor telepon tidak valid. Gunakan nomor seluler Indonesia.']);
        }

        $duplicate = RecipientContact::query()->where('blood_request_id', $request->id)->whereNull('revoked_at')->get()
            ->contains(fn (RecipientContact $contact) => $contact->phone === $phone);

        if ($duplicate) {
            throw ValidationException::withMessages(['phone' => 'Nomor ini sudah terdaftar sebagai kontak permintaan ini.']);
        }

        $contact = RecipientContact::query()->create([
            ...$data,
            'phone' => $phone,
            'blood_request_id' => $request->id,
            'verified_by' => $actor->id,
            'verified_at' => now(),
        ]);

        $this->auditLogger->log('recipient_contacts.verified', $contact, newValues: [
            'request' => $request->request_number, 'phone' => $contact->phone_masked,
            'legal_basis' => $contact->legal_basis, 'verification_method' => $contact->verification_method,
        ]);

        return $contact;
    }

    /**
     * Pencabutan persetujuan/opt-out: kontak tidak dapat dikirimi pesan lagi.
     */
    public function revoke(RecipientContact $contact, string $reason, User $actor): RecipientContact
    {
        if (! $contact->isActive()) {
            throw ValidationException::withMessages(['contact' => 'Kontak sudah dinonaktifkan.']);
        }

        $contact->forceFill(['revoked_at' => now(), 'revoked_by' => $actor->id, 'revoked_reason' => $reason])->save();
        $this->auditLogger->log('recipient_contacts.revoked', $contact, reason: $reason);

        return $contact;
    }
}
