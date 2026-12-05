<?php

namespace App\Services\Distribution;

use App\Models\BloodRequest;
use App\Models\BloodRequestAllocation;
use App\Models\BloodRequestEvent;
use App\Models\RecipientMessage;
use App\Models\User;
use App\Support\TableQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Query, penyajian data jejak unit, dan ringkasan laporan pengeluaran darah.
 */
class BloodOutflowService
{
    /**
     * @return array{from: string, to: string, hospital_id: string, component_type_id: string, abo: string, hospital_status: string, search: string}
     */
    public function filtersFromRequest(Request $request, bool $defaultRange = false): array
    {
        $from = (string) $request->input('from', $defaultRange ? now()->startOfMonth()->toDateString() : '');
        $to = (string) $request->input('to', $defaultRange ? now()->toDateString() : '');

        if ($defaultRange && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $status = (string) $request->input('hospital_status', '');
        if ($status === 'unconfirmed') {
            $status = 'dispatched';
        }

        return [
            'from' => $from,
            'to' => $to,
            'hospital_id' => (string) $request->input('hospital_id', ''),
            'component_type_id' => (string) $request->input('component_type_id', ''),
            'abo' => (string) $request->input('abo', ''),
            'hospital_status' => array_key_exists($status, config('stock.hospital_statuses', [])) ? $status : '',
            'search' => trim((string) $request->input('search', '')),
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<BloodRequestAllocation>
     */
    public function query(array $filters): Builder
    {
        $query = BloodRequestAllocation::query()
            ->select('blood_request_allocations.*')
            ->join('blood_dispatches as d', 'd.id', '=', 'blood_request_allocations.dispatch_id')
            ->join('blood_requests as r', 'r.id', '=', 'blood_request_allocations.blood_request_id')
            ->join('blood_components as c', 'c.id', '=', 'blood_request_allocations.blood_component_id')
            ->join('reference_items as t', 't.id', '=', 'c.component_type_id')
            ->leftJoin('hospitals as h', 'h.id', '=', 'r.hospital_id')
            ->where('blood_request_allocations.status', 'dispatched')
            ->with([
                'component:id,component_number,component_type_id,abo,rh,volume_ml,expires_at,status',
                'component.componentType:id,code,name',
                'dispatch:id,dispatch_number,blood_request_id,hospital_id,dispatched_at,dispatched_by,received_by_name,transport_note,evidence_path',
                'dispatch.dispatcher:id,name',
                'request:id,request_number,status,hospital_id,hospital_name,patient_reference,urgency,approved_by,approved_at,verified_by,verified_at',
                'request.hospital:id,name',
                'request.approver:id,name',
                'hospitalStatusUser:id,name',
                'reserver:id,name',
            ]);

        if (($filters['from'] ?? '') !== '') {
            $query->where('d.dispatched_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }
        if (($filters['to'] ?? '') !== '') {
            $query->where('d.dispatched_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }
        if (($filters['hospital_id'] ?? '') !== '') {
            $query->where('r.hospital_id', (int) $filters['hospital_id']);
        }
        if (($filters['component_type_id'] ?? '') !== '') {
            $query->where('c.component_type_id', (int) $filters['component_type_id']);
        }
        if (($filters['abo'] ?? '') !== '') {
            $query->where('c.abo', $filters['abo']);
        }
        if (($filters['hospital_status'] ?? '') !== '') {
            $query->where('blood_request_allocations.hospital_status', $filters['hospital_status']);
        }

        return $query;
    }

    /**
     * @param  array<string, string>  $filters
     * @return array{paginator: LengthAwarePaginator<BloodRequestAllocation>, table: TableQuery}
     */
    public function paginate(Request $request, array $filters): array
    {
        $table = TableQuery::fromRequest(
            request: $request,
            sortable: [
                'd.dispatched_at',
                'c.component_number',
                'd.dispatch_number',
                'r.request_number',
                'blood_request_allocations.hospital_status',
                'blood_request_allocations.hospital_status_at',
            ],
            searchable: [
                'c.component_number',
                'd.dispatch_number',
                'r.request_number',
                'd.received_by_name',
                'h.name',
                'r.hospital_name',
                't.code',
                't.name',
            ],
            defaultSort: 'd.dispatched_at',
            defaultDirection: 'desc',
        );

        return [
            'paginator' => $table->apply($this->query($filters)),
            'table' => $table,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function formatRow(BloodRequestAllocation $allocation, User $user): array
    {
        $hospitalStatus = $allocation->hospital_status ?: 'dispatched';
        $isNotifiable = array_key_exists($hospitalStatus, config('messaging.notifiable_hospital_statuses', []));

        return [
            'id' => $allocation->id,
            'component_id' => $allocation->blood_component_id,
            'component_number' => $allocation->component->component_number,
            'component_code' => $allocation->component->componentType->code,
            'component_name' => $allocation->component->componentType->name,
            'blood_group' => $allocation->component->bloodGroupLabel(),
            'compatibility' => $allocation->compatibility,
            'compatibility_label' => config("stock.compatibility_results.{$allocation->compatibility}", $allocation->compatibility),
            'dispatch_id' => $allocation->dispatch_id,
            'dispatch_number' => $allocation->dispatch->dispatch_number,
            'dispatched_at' => $allocation->dispatch->dispatched_at->toIso8601String(),
            'dispatcher_name' => $allocation->dispatch->dispatcher?->name,
            'received_by_name' => $allocation->dispatch->received_by_name,
            'has_dispatch_evidence' => $allocation->dispatch->evidence_path !== null,
            'request_id' => $allocation->blood_request_id,
            'request_number' => $allocation->request->request_number,
            'request_status' => $allocation->request->status,
            'request_status_label' => config("stock.request_statuses.{$allocation->request->status}", $allocation->request->status),
            'hospital' => $allocation->request->hospitalLabel(),
            'approved_by' => $allocation->request->approver?->name,
            'approved_at' => $allocation->request->approved_at?->toIso8601String(),
            'patient' => $allocation->request->maskedPatientReference(),
            'hospital_status' => $hospitalStatus,
            'hospital_status_label' => config("stock.hospital_statuses.{$hospitalStatus}", $hospitalStatus),
            'hospital_status_at' => $allocation->hospital_status_at?->toIso8601String(),
            'hospital_status_by' => $allocation->hospitalStatusUser?->name,
            'hospital_status_reason' => $allocation->hospital_status_reason,
            'has_hospital_evidence' => $allocation->hospital_evidence_path !== null,
            'return_received_at' => $allocation->return_received_at?->toIso8601String(),
            'can_communicate' => $user->can('recipient-communications.create') && $isNotifiable,
            'is_notifiable' => $isNotifiable,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detailPayload(BloodRequestAllocation $allocation, User $user): array
    {
        $allocation->load([
            'component:id,component_number,component_type_id,abo,rh,volume_ml,expires_at,status',
            'component.componentType:id,code,name',
            'dispatch:id,dispatch_number,blood_request_id,hospital_id,dispatched_at,dispatched_by,received_by_name,transport_note,evidence_path',
            'dispatch.dispatcher:id,name',
            'request.hospital:id,name',
            'request.creator:id,name',
            'request.verifier:id,name',
            'request.approver:id,name',
            'request.events' => fn ($q) => $q->with(['user:id,name', 'allocation.component:id,component_number'])->orderBy('created_at')->orderBy('id'),
            'reserver:id,name',
            'hospitalStatusUser:id,name',
        ]);

        $bloodRequest = $allocation->request;
        $canViewPatient = $user->can('distributions.view-patient');
        $hospitalStatus = $allocation->hospital_status ?: 'dispatched';
        $isNotifiable = array_key_exists($hospitalStatus, config('messaging.notifiable_hospital_statuses', []));

        $messages = RecipientMessage::query()
            ->where('blood_request_id', $bloodRequest->id)
            ->with(['template:id,name', 'creator:id,name'])
            ->orderBy('queued_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (RecipientMessage $message) => empty($message->allocation_ids) || in_array($allocation->id, $message->allocation_ids, true))
            ->values();

        return [
            'issue' => [
                ...$this->formatRow($allocation, $user),
                'volume_ml' => $allocation->component->volume_ml,
                'expires_at' => $allocation->component->expires_at->toIso8601String(),
                'compatibility_method' => $allocation->compatibility_method,
                'compatibility_note' => $allocation->compatibility_note,
                'group_override_reason' => $allocation->group_override_reason,
                'fefo_override_reason' => $allocation->fefo_override_reason,
                'reserved_by' => $allocation->reserver?->name,
                'reserved_at' => $allocation->reserved_at?->toIso8601String(),
                'transport_note' => $allocation->dispatch->transport_note,
                'next_statuses' => config("stock.hospital_transitions.{$hospitalStatus}", []),
            ],
            'request_summary' => [
                'id' => $bloodRequest->id,
                'request_number' => $bloodRequest->request_number,
                'source_label' => config("stock.request_sources.{$bloodRequest->source}", $bloodRequest->source),
                'status' => $bloodRequest->status,
                'status_label' => config("stock.request_statuses.{$bloodRequest->status}", $bloodRequest->status),
                'urgency' => $bloodRequest->urgency,
                'urgency_label' => config("stock.urgencies.{$bloodRequest->urgency}", $bloodRequest->urgency),
                'priority_label' => $bloodRequest->priority ? config("stock.priorities.{$bloodRequest->priority}", $bloodRequest->priority) : null,
                'hospital' => $bloodRequest->hospitalLabel(),
                'ward' => $bloodRequest->ward,
                'needed_at' => $bloodRequest->needed_at?->toIso8601String(),
                'created_at' => $bloodRequest->created_at?->toIso8601String(),
                'created_by' => $bloodRequest->creator?->name,
                'verified_at' => $bloodRequest->verified_at?->toIso8601String(),
                'verified_by' => $bloodRequest->verifier?->name,
                'approved_at' => $bloodRequest->approved_at?->toIso8601String(),
                'approved_by' => $bloodRequest->approver?->name,
                'requester_name' => $bloodRequest->requester_name,
                'requester_relation' => $bloodRequest->requester_relation,
                'requester_phone' => $canViewPatient ? $bloodRequest->requester_phone : $bloodRequest->requester_phone_masked,
                'patient_reference' => $canViewPatient ? $bloodRequest->patient_reference : $bloodRequest->maskedPatientReference(),
                'patient_initials' => $canViewPatient ? $bloodRequest->patient_initials : null,
                'patient_blood_group' => $bloodRequest->patient_abo ? $bloodRequest->patient_abo.(config("stock.rh.{$bloodRequest->patient_rh}") ?? '') : null,
                'indication' => $canViewPatient ? $bloodRequest->indication : null,
            ],
            'timeline' => $this->unitTimeline($bloodRequest, $allocation, $messages),
            'request_timeline' => $this->requestTimeline($bloodRequest),
            'communications' => $messages->map(fn (RecipientMessage $message) => [
                'id' => $message->id,
                'channel' => config("messaging.channels.{$message->channel}", strtoupper($message->channel)),
                'to_masked' => $message->to_masked,
                'template' => $message->template?->name,
                'usage_status' => $message->usage_status,
                'status' => $message->status,
                'status_label' => config("messaging.message_statuses.{$message->status}", $message->status),
                'creator' => $message->creator?->name,
                'queued_at' => $message->queued_at?->toIso8601String(),
                'sent_at' => $message->sent_at?->toIso8601String(),
            ])->all(),
            'can' => [
                'view_patient' => $canViewPatient,
                'view_request' => $user->can('blood-requests.view'),
                'print_dispatch' => $user->can('blood-dispatch.print'),
                'confirm_usage' => $user->can('usage-confirmations.create'),
                'communicate' => $user->can('recipient-communications.create') && $isNotifiable,
                'view_communications' => $user->can('recipient-communications.view'),
            ],
        ];
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<string, mixed>
     */
    public function reportSummary(array $filters): array
    {
        $rows = $this->query($filters)->orderBy('d.dispatched_at', 'desc')->get();
        $total = $rows->count();
        $statuses = config('stock.hospital_statuses', []);

        $byStatus = collect($statuses)->map(function (string $label, string $status) use ($rows) {
            return [
                'status' => $status,
                'label' => $label,
                'total' => $rows->where('hospital_status', $status)->count(),
            ];
        })->values()->all();

        $byHospital = $rows
            ->groupBy(fn (BloodRequestAllocation $row) => $row->request->hospitalLabel())
            ->map(fn (Collection $items, string $hospital) => [
                'label' => $hospital,
                'total' => $items->count(),
                'dispatched' => $items->where('hospital_status', 'dispatched')->count(),
                'received' => $items->where('hospital_status', 'received')->count(),
                'used' => $items->where('hospital_status', 'used')->count(),
                'returned' => $items->where('hospital_status', 'returned')->count(),
                'discarded' => $items->where('hospital_status', 'discarded')->count(),
            ])
            ->sortByDesc('total')
            ->values()
            ->all();

        $byComponent = $rows
            ->groupBy(fn (BloodRequestAllocation $row) => $row->component->componentType->code.' — '.$row->component->componentType->name)
            ->map(fn (Collection $items, string $label) => ['label' => $label, 'total' => $items->count()])
            ->sortByDesc('total')
            ->values()
            ->all();

        $byBloodGroup = $rows
            ->groupBy(fn (BloodRequestAllocation $row) => $row->component->bloodGroupLabel())
            ->map(fn (Collection $items, string $label) => ['label' => $label, 'total' => $items->count()])
            ->sortByDesc('total')
            ->values()
            ->all();

        return [
            'period' => ['from' => $filters['from'], 'to' => $filters['to']],
            'total' => $total,
            'unconfirmed' => $rows->where('hospital_status', 'dispatched')->count(),
            'received' => $rows->where('hospital_status', 'received')->count(),
            'used' => $rows->where('hospital_status', 'used')->count(),
            'returned' => $rows->where('hospital_status', 'returned')->count(),
            'returned_received' => $rows->where('hospital_status', 'returned')->whereNotNull('return_received_at')->count(),
            'discarded' => $rows->where('hospital_status', 'discarded')->count(),
            'byHospitalStatus' => $byStatus,
            'byHospital' => $byHospital,
            'byComponent' => $byComponent,
            'byBloodGroup' => $byBloodGroup,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function exportRows(array $filters, User $user, bool $allowUnmaskedPatient = false): array
    {
        $canViewPatient = $allowUnmaskedPatient && $user->can('distributions.view-patient');

        return $this->query($filters)
            ->orderBy('d.dispatched_at')
            ->get()
            ->map(function (BloodRequestAllocation $allocation) use ($canViewPatient): array {
                $status = $allocation->hospital_status ?: 'dispatched';

                return [
                    $allocation->component->component_number,
                    $allocation->component->componentType->code,
                    $allocation->component->bloodGroupLabel(),
                    $allocation->request->hospitalLabel(),
                    $allocation->request->request_number,
                    $canViewPatient ? ($allocation->request->patient_reference ?? '—') : ($allocation->request->maskedPatientReference() ?? '—'),
                    $allocation->request->approver?->name ?? '—',
                    $allocation->request->approved_at?->format('d/m/Y H:i') ?? '—',
                    $allocation->dispatch->dispatch_number,
                    $allocation->dispatch->dispatched_at->format('d/m/Y H:i'),
                    $allocation->dispatch->dispatcher?->name ?? '—',
                    $allocation->dispatch->received_by_name ?? '—',
                    $allocation->dispatch->evidence_path !== null ? 'Tersedia' : 'Belum diunggah',
                    config("stock.hospital_statuses.{$status}", $status),
                    $allocation->hospital_status_at?->format('d/m/Y H:i') ?? '—',
                    $allocation->hospital_status_reason ?? '—',
                ];
            })
            ->all();
    }

    /**
     * @return list<string>
     */
    public function exportHeaders(): array
    {
        return [
            'No. Kantong',
            'Komponen',
            'Gol. Darah',
            'Rumah Sakit',
            'No. Permintaan',
            'Ref. Pasien',
            'Disetujui Oleh',
            'Waktu Approval',
            'No. Serah Terima',
            'Waktu Pengeluaran',
            'Petugas Penyerah',
            'Penerima RS',
            'Bukti Serah Terima',
            'Status Pemakaian RS',
            'Waktu Konfirmasi RS',
            'Keterangan',
        ];
    }

    /**
     * @param  Collection<int, RecipientMessage>  $messages
     * @return list<array<string, mixed>>
     */
    private function unitTimeline(BloodRequest $bloodRequest, BloodRequestAllocation $allocation, Collection $messages): array
    {
        $entries = $bloodRequest->events
            ->filter(fn (BloodRequestEvent $event) => $event->allocation_id === null || $event->allocation_id === $allocation->id)
            ->map(fn (BloodRequestEvent $event) => [
                'id' => 'evt-'.$event->id,
                'scope' => $event->allocation_id === null ? 'request' : 'unit',
                'event' => $event->event,
                'from' => $event->from_status,
                'to' => $event->to_status,
                'note' => $event->note,
                'user' => $event->user?->name,
                'actor_label' => $event->actor_label,
                'created_at' => $event->created_at?->toIso8601String(),
                'sort_at' => $event->created_at?->timestamp ?? 0,
            ]);

        if ($allocation->return_received_at !== null) {
            $entries->push([
                'id' => 'return-'.$allocation->id,
                'scope' => 'unit',
                'event' => 'return_received',
                'from' => 'returned',
                'to' => 'received_udd',
                'note' => 'Kantong retur diterima kembali di UDD.',
                'user' => null,
                'actor_label' => 'Petugas UDD',
                'created_at' => $allocation->return_received_at->toIso8601String(),
                'sort_at' => $allocation->return_received_at->timestamp,
            ]);
        }

        foreach ($messages as $message) {
            $timestamp = $message->sent_at ?? $message->queued_at ?? $message->created_at;
            $statusLabel = config("messaging.message_statuses.{$message->status}", $message->status);
            $channelLabel = config("messaging.channels.{$message->channel}", strtoupper($message->channel));

            $entries->push([
                'id' => 'msg-'.$message->id,
                'scope' => 'communication',
                'event' => 'communication_'.$message->status,
                'from' => null,
                'to' => $message->status,
                'note' => "{$channelLabel} ke {$message->to_masked} — status: {$statusLabel}",
                'user' => $message->creator?->name,
                'actor_label' => null,
                'created_at' => $timestamp?->toIso8601String(),
                'sort_at' => $timestamp?->timestamp ?? 0,
            ]);
        }

        return $entries
            ->sortBy('sort_at')
            ->values()
            ->map(function (array $entry): array {
                unset($entry['sort_at']);

                return $entry;
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function requestTimeline(BloodRequest $bloodRequest): array
    {
        return $bloodRequest->events->map(fn (BloodRequestEvent $event) => [
            'id' => $event->id,
            'event' => $event->event,
            'from' => $event->from_status,
            'to' => $event->to_status,
            'note' => trim(($event->allocation?->component ? "[{$event->allocation->component->component_number}] " : '').($event->note ?? '')),
            'user' => $event->user?->name,
            'actor_label' => $event->actor_label,
            'created_at' => $event->created_at?->toIso8601String(),
        ])->all();
    }
}
