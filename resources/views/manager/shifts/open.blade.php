@php
    $statusMap = [
        'pending_manager' => ['Menunggu Manajer', 'bg-amber-50 text-amber-800 border-amber-200', 'clock'],
        'approved' => ['Disetujui', 'bg-emerald-50 text-emerald-800 border-emerald-200', 'check-circle'],
        'rejected' => ['Ditolak', 'bg-red-50 text-red-800 border-red-200', 'x-circle'],
    ];
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
                    <span>Manager</span>
                    <i data-lucide="chevron-right" class="w-3 h-3"></i>
                    <span class="text-indigo-600 font-medium">Shift Terbuka</span>
                </div>
                <h1 class="text-xl md:text-2xl font-bold text-slate-900 tracking-tight">
                    Kelola Shift Terbuka (Open Shift)
                </h1>
                <p class="text-xs md:text-sm text-slate-500 mt-0.5">
                    Publikasikan kuota shift lembur/tambahan dan tinjau klaim dari staf berdasarkan urutan waktu.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-600 border border-indigo-100">
                    <i data-lucide="shield-check" class="h-3.5 w-3.5"></i>
                    Manajer
                </span>
            </div>
        </div>
    </x-slot>

    <div 
        class="space-y-6" 
        x-data="{
            activeTab: 'pending',
            showBroadcastModal: {{ Js::from(session('errors')?->any() && ! old('rejection_reason')) }},
            showRejectModal: false,
            rejectClaimId: null,
            rejectEmployeeName: '',
            rejectShiftTitle: '',
            rejectActionUrl: '',
            rejectionReason: '',
            openRejectModal(id, employeeName, shiftTitle, url) {
                this.rejectClaimId = id;
                this.rejectEmployeeName = employeeName;
                this.rejectShiftTitle = shiftTitle;
                this.rejectActionUrl = url;
                this.rejectionReason = '';
                this.showRejectModal = true;
            },
            closeRejectModal() {
                this.showRejectModal = false;
            },
            broadcastSource: {{ Js::from(old('broadcast_source', 'new')) }},
            isGlobalManager: {{ $isGlobalManager ? 'true' : 'false' }},
            broadcastScope: {{ Js::from(old('broadcast_scope', 'department')) }},
            filterDeptId: '',
            templates: {{ Js::from($templates) }},
            existingShifts: {{ Js::from($existingUnderstaffedShifts) }},
            selectedTemplateId: {{ Js::from(old('template_id', '')) }},
            selectedExistingShiftId: {{ Js::from(old('existing_shift_id', '')) }},
            selectedDepartmentId: {{ Js::from(old('department_id', $departments->first()?->id ?? '')) }},
            openSlots: {{ Js::from(old('open_slots', 1)) }},
            isExistingGlobal: {{ Js::from((bool) old('is_global_broadcast')) }},
            startTime: {{ Js::from(old('start_time', '')) }},
            endTime: {{ Js::from(old('end_time', '')) }},
            get filteredExistingShifts() {
                if (!this.filterDeptId) return this.existingShifts;
                return this.existingShifts.filter(s => s.dept_id == this.filterDeptId);
            },
            get selectedExistingShift() {
                return this.existingShifts.find(s => s.id == this.selectedExistingShiftId) || null;
            },
            onExistingShiftChange() {
                if (this.selectedExistingShift) {
                    this.openSlots = this.selectedExistingShift.remaining_slots || 1;
                }
            },
            onTemplateChange() {
                const tmpl = this.templates.find(t => t.id == this.selectedTemplateId);
                if (tmpl) {
                    const today = new Date().toISOString().slice(0, 10);
                    this.startTime = today + 'T' + tmpl.start_time.slice(0, 5);
                    this.endTime = today + 'T' + tmpl.end_time.slice(0, 5);
                }
            }
        }"
    >
        {{-- Flash Messages --}}
        @if (session('success'))
            <div class="bg-emerald-50 text-emerald-800 p-4 rounded-xl border border-emerald-200 shadow-card flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="check-circle" class="h-5 w-5 text-emerald-600 shrink-0"></i>
                    <span class="text-sm font-medium">{{ session('success') }}</span>
                </div>
            </div>
        @endif

        @if (session('error'))
            <div class="bg-red-50 text-red-800 p-4 rounded-xl border border-red-200 shadow-card flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="alert-circle" class="h-5 w-5 text-red-600 shrink-0"></i>
                    <span class="text-sm font-medium">{{ session('error') }}</span>
                </div>
            </div>
        @endif

        @if (session('info'))
            <div class="bg-blue-50 text-blue-800 p-4 rounded-xl border border-blue-200 shadow-card flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="info" class="h-5 w-5 text-blue-600 shrink-0"></i>
                    <span class="text-sm font-medium">{{ session('info') }}</span>
                </div>
            </div>
        @endif

        {{-- Tabs Header & Action Button --}}
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="flex overflow-x-auto p-1 bg-white border border-slate-200 rounded-xl shadow-card max-w-full">
                <button 
                    type="button" 
                    @click="activeTab = 'pending'"
                    :class="activeTab === 'pending' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-900'"
                    class="relative px-3 sm:px-4 py-2 sm:py-2.5 text-xs md:text-sm font-semibold rounded-xl transition-all flex items-center gap-2 shrink-0"
                >
                    <i data-lucide="clock" class="h-4 w-4"></i>
                    <span>Antrean Klaim</span>
                    @if ($pendingClaims->count() > 0)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                              :class="activeTab === 'pending' ? 'bg-white text-indigo-600' : 'bg-indigo-600 text-white'">
                            {{ $pendingClaims->count() }}
                        </span>
                    @endif
                </button>

                <button 
                    type="button" 
                    @click="activeTab = 'active_shifts'"
                    :class="activeTab === 'active_shifts' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-900'"
                    class="px-3 sm:px-4 py-2 sm:py-2.5 text-xs md:text-sm font-semibold rounded-xl transition-all flex items-center gap-2 shrink-0"
                >
                    <i data-lucide="megaphone" class="h-4 w-4"></i>
                    <span>Open Shift Aktif</span>
                    @if ($openShifts->total() > 0)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                              :class="activeTab === 'active_shifts' ? 'bg-white text-indigo-600' : 'bg-indigo-50 text-indigo-600 border border-slate-200'">
                            {{ $openShifts->total() }}
                        </span>
                    @endif
                </button>

                <button 
                    type="button" 
                    @click="activeTab = 'history'"
                    :class="activeTab === 'history' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-500 hover:text-slate-900'"
                    class="px-3 sm:px-4 py-2 sm:py-2.5 text-xs md:text-sm font-semibold rounded-xl transition-all flex items-center gap-2 shrink-0"
                >
                    <i data-lucide="history" class="h-4 w-4"></i>
                    <span>Riwayat Keputusan</span>
                    @if ($claimHistory->total() > 0)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                              :class="activeTab === 'history' ? 'bg-white text-indigo-600' : 'bg-indigo-50 text-slate-500 border border-slate-200'">
                            {{ $claimHistory->total() }}
                        </span>
                    @endif
                </button>
            </div>

            <button 
                type="button" 
                @click="showBroadcastModal = true"
                class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-xs md:text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 transition shadow-xs"
            >
                <i data-lucide="plus" class="h-4 w-4"></i>
                <span>Broadcast Open Shift</span>
            </button>
        </div>

        {{-- TAB 1: PENDING CLAIMS QUEUE (ORDERED BY MICROSECOND APPLIED_AT) --}}
        <div x-show="activeTab === 'pending'" class="space-y-4">
            @forelse ($pendingClaims as $claim)
                @php
                    $shift = $claim->shift;
                    $currentAssignments = $shift->shiftAssignments()->count();
                    $remaining = max(0, $shift->quota - $currentAssignments);
                @endphp
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-card hover:border-indigo-600/40 hover:shadow-xs transition-all">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                        <div class="space-y-3 flex-1 min-w-0">
                            {{-- Header tags --}}
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                    <i data-lucide="clock" class="h-3.5 w-3.5"></i>
                                    Menunggu Persetujuan
                                </span>
                                <span class="text-xs text-slate-500 flex items-center gap-1">
                                    <span>Waktu Pengajuan:</span>
                                    <strong class="text-slate-900 font-mono">{{ $claim->applied_at ? $claim->applied_at->format('H:i:s.u') : $claim->created_at->format('H:i:s') }}</strong>
                                </span>
                                <span class="text-xs text-emerald-700 font-semibold bg-emerald-50 px-2.5 py-0.5 rounded-md border border-emerald-200">
                                    Sisa Kuota: {{ $remaining }} / {{ $shift->quota }}
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                                {{-- Karyawan Pemohon --}}
                                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5 flex flex-col justify-between">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-white border border-slate-200 text-indigo-600 font-bold text-xs flex items-center justify-center shrink-0 shadow-card">
                                            {{ strtoupper(substr($claim->user->name, 0, 2)) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5">
                                                <p class="font-bold text-slate-900 text-sm leading-tight truncate">{{ $claim->user->name }}</p>
                                                @php
                                                    $cType = $claim->user->employment_type ?? 'full_time';
                                                    $cBadge = match ($cType) {
                                                        'full_time' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                                        'part_time' => 'bg-sky-50 text-sky-700 border-sky-200',
                                                        default => 'bg-purple-50 text-purple-700 border-purple-200',
                                                    };
                                                    $cLabel = match ($cType) {
                                                        'full_time' => 'FT',
                                                        'part_time' => 'PT',
                                                        default => 'FL',
                                                    };
                                                    $cTitle = match ($cType) {
                                                        'full_time' => 'Staf Penuh Waktu (Full-Time)',
                                                        'part_time' => 'Staf Paruh Waktu (Part-Time)',
                                                        default => 'Pekerja Lepas (Freelance)',
                                                    };
                                                @endphp
                                                <span class="text-[9px] font-bold uppercase border px-1.5 py-0.2 rounded-md {{ $cBadge }}" title="{{ $cTitle }}">
                                                    {{ $cLabel }}
                                                </span>
                                            </div>
                                            <p class="text-xs text-slate-500 mt-0.5">{{ $claim->user->position?->name ?? 'Staf' }} &bull; {{ $claim->user->department?->name ?? '-' }}</p>
                                        </div>
                                    </div>
                                    <div class="mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                                        <span>Email Kontak:</span>
                                        <span class="font-mono text-slate-900 truncate max-w-[200px]">{{ $claim->user->email }}</span>
                                    </div>
                                </div>

                                {{-- Shift yang Diminta --}}
                                <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5 flex flex-col justify-between">
                                    <div>
                                        <div class="flex items-center justify-between gap-2 mb-1">
                                            <p class="text-sm font-bold text-slate-900 truncate">{{ $shift->title }}</p>
                                            @if ($shift->is_global_broadcast)
                                                <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-md bg-purple-100 text-purple-700 border border-purple-200 shrink-0">
                                                    <i data-lucide="globe" class="h-3 w-3"></i> Global
                                                </span>
                                            @endif
                                        </div>
                                        <p class="text-xs text-slate-500 flex items-center gap-1.5 mt-0.5">
                                            <i data-lucide="calendar" class="h-3.5 w-3.5 text-indigo-600 shrink-0"></i>
                                            <span class="font-medium text-slate-900">{{ $shift->start_time->translatedFormat('l, d M Y') }}</span>
                                            <span>&bull;</span>
                                            <span>{{ $shift->start_time->format('H:i') }} - {{ $shift->end_time->format('H:i') }} {{ $timezoneAbbr ?? 'WIB' }}</span>
                                        </p>
                                    </div>
                                    <div class="mt-2.5 pt-2 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                                        <span>Departemen Asal:</span>
                                        <span class="font-semibold text-slate-900">{{ $shift->department?->name ?? 'Lintas Departemen' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Action Buttons --}}
                        <div class="flex items-center gap-2.5 shrink-0 pt-2 lg:pt-0 border-t lg:border-t-0 border-slate-100">
                            <button 
                                type="button" 
                                class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-semibold text-red-700 bg-red-50 hover:bg-red-100 border border-red-200 transition cursor-pointer"
                                data-claim-id="{{ $claim->id }}"
                                data-employee-name="{{ $claim->user->name }}"
                                data-shift-title="{{ $shift->title }}"
                                data-action-url="{{ route('manager.open-shifts.claims.reject', $claim) }}"
                                @click="openRejectModal($el.dataset.claimId, $el.dataset.employeeName, $el.dataset.shiftTitle, $el.dataset.actionUrl)"
                            >
                                <i data-lucide="x" class="h-3.5 w-3.5"></i>
                                Tolak
                            </button>

                            <form method="POST" action="{{ route('manager.open-shifts.claims.approve', $claim) }}">
                                @csrf
                                <button 
                                    type="submit" 
                                    class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition"
                                    onclick="return confirm('Apakah Anda yakin ingin menyetujui klaim ini? Jadwal akan langsung ditugaskan kepada staf ini secara atomik.')"
                                >
                                    <i data-lucide="check" class="h-3.5 w-3.5"></i>
                                    Setujui & Tugaskan
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl border border-slate-200 p-12 text-center shadow-card">
                    <div class="w-14 h-14 rounded-xl bg-emerald-50 text-emerald-600 mx-auto flex items-center justify-center mb-3">
                        <i data-lucide="check-circle-2" class="h-7 w-7"></i>
                    </div>
                    <p class="font-bold text-slate-900 text-base">Tidak Ada Klaim yang Menunggu Persetujuan</p>
                    <p class="text-xs md:text-sm text-slate-500 mt-1 max-w-md mx-auto">
                        Saat ada staf yang mengajukan klaim untuk open shift mode approval, pengajuan akan masuk ke antrean ini secara real-time.
                    </p>
                </div>
            @endforelse
        </div>

        {{-- TAB 2: ACTIVE OPEN SHIFTS --}}
        <div x-show="activeTab === 'active_shifts'" class="space-y-4" style="display: none;">
            @if ($openShifts->isEmpty())
                <div class="bg-white rounded-xl border border-slate-200 p-12 text-center shadow-card">
                    <div class="w-14 h-14 rounded-xl bg-indigo-50 text-indigo-600 mx-auto flex items-center justify-center mb-3">
                        <i data-lucide="megaphone" class="h-7 w-7"></i>
                    </div>
                    <p class="font-bold text-slate-900 text-base">Belum Ada Open Shift Aktif</p>
                    <p class="text-xs md:text-sm text-slate-500 mt-1 max-w-md mx-auto">
                        Klik tombol "Broadcast Open Shift" di kanan atas untuk mempublikasikan alokasi kuota shift tambahan baru atau shift kekurangan personel.
                    </p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    @foreach ($openShifts as $shift)
                        @php
                            $filledCount = $shift->shift_assignments_count;
                            $quota = $shift->quota;
                            $percentage = $quota > 0 ? min(100, round(($filledCount / $quota) * 100)) : 0;
                            $isInstant = !$shift->requires_approval;
                            $remaining = max(0, $quota - $filledCount);
                        @endphp
                        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-card hover:border-indigo-600/40 hover:shadow-xs transition-all flex flex-col justify-between">
                            <div class="space-y-3">
                                <div class="flex items-center justify-between gap-2">
                                    @if ($isInstant)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <i data-lucide="zap" class="h-3 w-3"></i> Instant FCFS
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200">
                                            <i data-lucide="shield-alert" class="h-3 w-3"></i> Butuh Approval
                                        </span>
                                    @endif

                                    <span class="text-xs font-bold {{ $remaining <= 1 ? 'text-amber-600' : 'text-slate-600' }}">
                                        {{ $remaining }} slot tersisa
                                    </span>
                                </div>

                                <div>
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <h4 class="font-bold text-slate-900 text-base leading-snug">{{ $shift->title }}</h4>
                                        @if ($shift->is_global_broadcast)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-purple-100 text-purple-700 border border-purple-200">
                                                <i data-lucide="globe" class="h-3 w-3"></i> Global Broadcast
                                            </span>
                                        @endif
                                    </div>
                                    <p class="text-xs text-slate-500 mt-0.5">
                                        @if ($shift->is_global_broadcast)
                                            Semua Departemen {{ $shift->department ? '('.$shift->department->name.')' : '' }}
                                        @else
                                            {{ $shift->department?->name ?? 'Departemen Terkait' }}
                                        @endif
                                    </p>
                                </div>

                                <div class="text-xs text-slate-700 bg-slate-50 rounded-xl p-3 border border-slate-200 space-y-1">
                                    <p class="font-semibold text-slate-900 flex items-center gap-1.5">
                                        <i data-lucide="calendar" class="h-3.5 w-3.5 text-indigo-600"></i>
                                        <span>{{ $shift->start_time->translatedFormat('l, d M Y') }}</span>
                                    </p>
                                    <p class="text-[11px] text-slate-500 flex items-center gap-1.5">
                                        <i data-lucide="clock" class="h-3.5 w-3.5 text-slate-400"></i>
                                        <span>{{ $shift->start_time->format('H:i') }} - {{ $shift->end_time->format('H:i') }} {{ $timezoneAbbr ?? 'WIB' }}</span>
                                    </p>
                                </div>

                                <div class="space-y-1.5">
                                    <div class="flex justify-between text-xs">
                                        <span class="text-slate-500">Terisi: <strong class="text-slate-900">{{ $filledCount }}</strong> / {{ $quota }} Slot</span>
                                        <span class="font-bold text-indigo-600">{{ $percentage }}%</span>
                                    </div>
                                    <div class="w-full bg-slate-100 rounded-full h-2 overflow-hidden border border-slate-200/60">
                                        <div class="h-2 rounded-full bg-indigo-600 transition-all duration-300" style="width: {{ $percentage }}%"></div>
                                    </div>
                                </div>
                            </div>

                            <div class="pt-3 mt-4 border-t border-slate-100">
                                <form method="POST" action="{{ route('manager.open-shifts.close', $shift) }}">
                                    @csrf
                                    <button 
                                        type="submit" 
                                        class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold text-red-700 bg-red-50 hover:bg-red-100 border border-red-200 transition"
                                        onclick="return confirm('Apakah Anda yakin ingin menutup pendaftaran shift terbuka ini?')"
                                    >
                                        <i data-lucide="x" class="h-3.5 w-3.5"></i>
                                        Tutup Broadcast
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="mt-4">
                    {{ $openShifts->links() }}
                </div>
            @endif
        </div>

        {{-- TAB 3: RIWAYAT KEPUTUSAN --}}
        <div x-show="activeTab === 'history'" class="space-y-4" style="display: none;">
            @forelse ($claimHistory as $claim)
                @php
                    $shift = $claim->shift;
                    [$statusLabel, $statusClass, $statusIcon] = $statusMap[$claim->status] ?? [$claim->status, 'bg-slate-100 text-slate-700 border-slate-200', 'clock'];
                @endphp
                <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-card hover:border-indigo-600/30 transition-all">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div class="space-y-1.5 min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-md text-xs font-semibold border {{ $statusClass }}">
                                    <i data-lucide="{{ $statusIcon }}" class="h-3 w-3"></i>
                                    {{ $statusLabel }}
                                </span>
                                <span class="text-xs font-bold text-slate-900">
                                    {{ $shift->title }}
                                </span>
                                <span class="text-xs text-slate-500">
                                    ({{ $shift->start_time->translatedFormat('d M Y, H:i') }})
                                </span>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <p class="text-sm font-bold text-slate-900">
                                    {{ $claim->user->name }}
                                    <span class="text-xs font-normal text-slate-400">({{ $claim->user->position?->name ?? 'Staf' }})</span>
                                </p>
                                @php
                                    $histType = $claim->user->employment_type ?? 'full_time';
                                    $histBadge = match ($histType) {
                                        'full_time' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                        'part_time' => 'bg-sky-50 text-sky-700 border-sky-200',
                                        default => 'bg-purple-50 text-purple-700 border-purple-200',
                                    };
                                    $histLabel = match ($histType) {
                                        'full_time' => 'FT',
                                        'part_time' => 'PT',
                                        default => 'FL',
                                    };
                                @endphp
                                <span class="text-[9px] font-bold uppercase border px-1.5 py-0.5 rounded-md {{ $histBadge }}">
                                    {{ $histLabel }}
                                </span>
                            </div>

                            <p class="text-xs text-slate-500">
                                Diajukan: <span class="font-mono text-slate-600">{{ $claim->applied_at ? $claim->applied_at->format('d M Y, H:i:s.u') : '-' }}</span> &bull;
                                Ditinjau oleh: <span class="font-medium text-slate-900">{{ $claim->approvedBy?->name ?? 'Sistem FCFS' }}</span>
                            </p>
                            @if ($claim->status === 'rejected' && $claim->rejection_reason)
                                <div class="mt-2 p-2.5 rounded-xl bg-red-50/70 border border-red-100 text-xs text-red-700">
                                    <span class="font-bold">Alasan Penolakan:</span> {{ $claim->rejection_reason }}
                                </div>
                            @endif
                        </div>

                        <div class="text-xs text-slate-500 sm:text-right shrink-0">
                            <p class="text-[11px] text-slate-400">Keputusan:</p>
                            <p class="font-semibold text-slate-900">{{ $claim->updated_at->translatedFormat('d M Y') }}</p>
                        </div>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl border border-slate-200 p-12 text-center shadow-card">
                    <div class="w-14 h-14 rounded-xl bg-indigo-50 text-indigo-600 mx-auto flex items-center justify-center mb-3">
                        <i data-lucide="history" class="h-7 w-7"></i>
                    </div>
                    <p class="font-bold text-slate-900 text-base">Belum Ada Riwayat Keputusan Klaim</p>
                    <p class="text-xs md:text-sm text-slate-500 mt-1 max-w-sm mx-auto">
                        Daftar klaim yang telah disetujui atau ditolak akan tersimpan secara terstruktur di sini.
                    </p>
                </div>
            @endforelse

            <div class="mt-4">
                {{ $claimHistory->links() }}
            </div>
        </div>

        {{-- MODAL BROADCAST OPEN SHIFT BARU --}}
        <div 
            x-show="showBroadcastModal" 
            class="fixed inset-0 z-50 overflow-y-auto" 
            style="display: none;"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
        >
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs" @click="showBroadcastModal = false"></div>

            <div class="relative min-h-screen flex items-center justify-center p-4">
                <div class="relative bg-white rounded-xl max-w-lg w-full p-6 shadow-xl border border-slate-200 space-y-5 my-8">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Broadcast Open Shift Dadakan</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Buka alokasi kuota shift tambahan untuk staf departemen.</p>
                        </div>
                        <button type="button" @click="showBroadcastModal = false" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition">
                            <i data-lucide="x" class="h-5 w-5"></i>
                        </button>
                    </div>

                    <form method="POST" action="{{ route('manager.open-shifts.broadcast') }}" class="space-y-4">
                        @csrf

                        @if (session('errors')?->any())
                            <ul role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                                @foreach (session('errors')->all() as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        @endif

                        {{-- 1. Pilihan Sumber Open Shift (Shift Baru vs Shift Kurang Staf) --}}
                        <div>
                            <label class="block text-xs font-bold text-slate-900 uppercase tracking-wider mb-2">
                                Tipe Open Shift: <span class="text-red-500">*</span>
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <label 
                                    class="relative flex flex-col p-3.5 rounded-xl border cursor-pointer transition-all"
                                    :class="broadcastSource === 'new' ? 'border-indigo-600 bg-indigo-600/5 font-semibold text-indigo-600 shadow-xs' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                >
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2">
                                            <i data-lucide="plus-circle" class="h-4 w-4"></i>
                                            <span class="text-xs">Shift Tambahan Baru</span>
                                        </div>
                                        <input type="radio" name="broadcast_source" value="new" x-model="broadcastSource" class="hidden">
                                        <span class="w-4 h-4 rounded-full border flex items-center justify-center"
                                              :class="broadcastSource === 'new' ? 'border-indigo-600 bg-indigo-600' : 'border-slate-300'">
                                            <span class="w-1.5 h-1.5 rounded-full bg-white" x-show="broadcastSource === 'new'"></span>
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 font-normal mt-1.5">Buat jadwal shift dadakan / lembur baru.</p>
                                </label>

                                <label 
                                    class="relative flex flex-col p-3.5 rounded-xl border cursor-pointer transition-all"
                                    :class="broadcastSource === 'existing' ? 'border-indigo-600 bg-indigo-600/5 font-semibold text-indigo-600 shadow-xs' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                >
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2">
                                            <i data-lucide="alert-circle" class="h-4 w-4 text-amber-500"></i>
                                            <span class="text-xs">Shift Kurang Staf</span>
                                        </div>
                                        <input type="radio" name="broadcast_source" value="existing" x-model="broadcastSource" class="hidden">
                                        <span class="w-4 h-4 rounded-full border flex items-center justify-center"
                                              :class="broadcastSource === 'existing' ? 'border-indigo-600 bg-indigo-600' : 'border-slate-300'">
                                            <span class="w-1.5 h-1.5 rounded-full bg-white" x-show="broadcastSource === 'existing'"></span>
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 font-normal mt-1.5">
                                        Buka slot dari shift terjadwal ({{ $existingUnderstaffedShifts->count() }} tersedia).
                                    </p>
                                </label>
                            </div>
                        </div>

                        {{-- ======================================================== --}}
                        {{-- OPSI A: SHIFT JADWAL YANG KEKURANGAN STAF                --}}
                        {{-- ======================================================== --}}
                        <div x-show="broadcastSource === 'existing'" class="space-y-4" style="display: none;">
                            @if ($existingUnderstaffedShifts->isEmpty())
                                <div class="bg-amber-50 border border-amber-200 text-amber-800 rounded-xl p-3.5 text-xs">
                                    <div class="flex items-start gap-2.5">
                                        <i data-lucide="info" class="h-4 w-4 text-amber-600 shrink-0 mt-0.5"></i>
                                        <div>
                                            <p class="font-bold">Tidak ada shift terjadwal yang kekurangan staf</p>
                                            <p class="text-[11px] text-amber-700 mt-0.5">Semua shift terjadwal mendatang saat ini sudah memiliki staf lengkap. Silakan pilih opsi "Shift Tambahan Baru" jika ingin menambah shift baru.</p>
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div>
                                    <div class="flex items-center justify-between mb-1.5">
                                        <label for="existing_shift_id" class="block text-xs font-semibold text-slate-900">
                                            Pilih Shift yang Kekurangan Karyawan: <span class="text-red-500">*</span>
                                        </label>

                                        @if ($isGlobalManager)
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-[10px] text-slate-500">Filter:</span>
                                                <select 
                                                    id="filter_dept" 
                                                    x-model="filterDeptId"
                                                    @change="selectedExistingShiftId = ''"
                                                    class="text-[11px] rounded-lg border border-slate-300 py-0.5 px-2 bg-white text-slate-700 focus:border-indigo-600"
                                                >
                                                    <option value="">Semua Dept ({{ $existingUnderstaffedShifts->count() }})</option>
                                                    @foreach ($departments as $dept)
                                                        <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        @endif
                                    </div>

                                    <select 
                                        id="existing_shift_id" 
                                        name="existing_shift_id" 
                                        x-model="selectedExistingShiftId"
                                        @change="onExistingShiftChange()"
                                        :disabled="broadcastSource !== 'existing'"
                                        :required="broadcastSource === 'existing'"
                                        class="w-full text-xs md:text-sm rounded-xl border border-slate-300 px-3 py-2.5 focus:border-indigo-600 focus:ring-indigo-600 bg-white disabled:bg-slate-100 disabled:text-slate-400"
                                    >
                                        <option value="" disabled selected>-- Pilih Shift Terjadwal --</option>
                                        <template x-for="s in filteredExistingShifts" :key="s.id">
                                            <option :value="s.id" x-text="s.formatted_option"></option>
                                        </template>
                                    </select>
                                </div>

                                {{-- Preview Card Shift Terpilih --}}
                                <template x-if="selectedExistingShift">
                                    <div class="bg-slate-50 border border-slate-200 rounded-xl p-3.5 space-y-2">
                                        <div class="flex items-center justify-between">
                                            <p class="font-bold text-slate-900 text-xs" x-text="selectedExistingShift.title"></p>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800">
                                                Kurang <span x-text="selectedExistingShift.remaining_slots" class="mx-0.5"></span> Staf
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-slate-500">
                                            <span x-text="selectedExistingShift.department ? selectedExistingShift.department.name : 'Lintas Departemen'"></span> &bull;
                                            Waktu: <span class="font-medium text-slate-700" x-text="selectedExistingShift.start_time.substring(0, 16) + ' s/d ' + selectedExistingShift.end_time.substring(11, 16)"></span>
                                        </p>
                                        <p class="text-[11px] text-slate-600">
                                            Staf terisi saat ini: <strong x-text="selectedExistingShift.shift_assignments_count"></strong> / <strong x-text="selectedExistingShift.quota"></strong> kuota total.
                                        </p>
                                    </div>
                                </template>

                                <div>
                                    <label for="open_slots" class="block text-xs font-semibold text-slate-900 mb-1.5">
                                        Jumlah Slot Terbuka yang Dibutuhkan untuk Diisi: <span class="text-red-500">*</span>
                                    </label>
                                    <input 
                                        type="number" 
                                        id="open_slots" 
                                        name="open_slots" 
                                        min="1" 
                                        max="50" 
                                        x-model.number="openSlots"
                                        :disabled="broadcastSource !== 'existing'"
                                        placeholder="Contoh: 2"
                                        class="w-full text-xs md:text-sm rounded-xl border border-slate-300 px-3 py-2.5 focus:border-indigo-600 focus:ring-indigo-600 disabled:bg-slate-100 disabled:text-slate-400"
                                    >
                                    <template x-if="selectedExistingShift">
                                        <div class="mt-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 text-xs text-slate-600 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1">
                                            <span>
                                                Staf terjadwal saat ini: <strong class="text-slate-800" x-text="selectedExistingShift.shift_assignments_count"></strong> orang + 
                                                Slot terbuka: <strong class="text-indigo-600" x-text="openSlots || 0"></strong> slot
                                            </span>
                                            <span class="font-bold text-slate-900">
                                                Kuota total menjadi: <span class="text-indigo-600" x-text="parseInt(selectedExistingShift.shift_assignments_count || 0) + parseInt(openSlots || 0)"></span> staf
                                            </span>
                                        </div>
                                    </template>
                                </div>

                                @if ($isGlobalManager)
                                    <div class="flex items-start gap-2.5 p-3 rounded-xl bg-purple-50/60 border border-purple-200/80">
                                        <input 
                                            type="checkbox" 
                                            id="is_global_broadcast_existing" 
                                            name="is_global_broadcast" 
                                            value="1" 
                                            x-model="isExistingGlobal"
                                            :disabled="broadcastSource !== 'existing'"
                                            class="rounded border-purple-300 text-purple-600 focus:ring-purple-500 mt-0.5"
                                        >
                                        <label for="is_global_broadcast_existing" class="text-xs text-purple-900 cursor-pointer">
                                            <span class="font-bold flex items-center gap-1.5">
                                                <i data-lucide="globe" class="h-3.5 w-3.5 text-purple-600"></i>
                                                Buka sebagai Global Broadcast
                                            </span>
                                            <p class="text-[11px] text-purple-700 mt-0.5">
                                                Izinkan staf dari departemen lain ikut mengklaim slot kosong shift ini (solusi cepat saat kekurangan personel di departemen tersebut).
                                            </p>
                                        </label>
                                    </div>
                                @endif
                            @endif
                        </div>

                        {{-- ======================================================== --}}
                        {{-- OPSI B: FORM BUAT SHIFT TAMBAHAN / BARU                  --}}
                        {{-- ======================================================== --}}
                        <div x-show="broadcastSource === 'new'" class="space-y-4">
                            {{-- Judul Shift --}}
                            <div>
                                <label for="title" class="block text-xs font-semibold text-slate-900 mb-1.5">
                                    Judul Shift: <span class="text-red-500">*</span>
                                </label>
                                <input 
                                    type="text" 
                                    id="title" value="{{ old('title') }}"
                                    name="title" 
                                    :disabled="broadcastSource !== 'new'"
                                    :required="broadcastSource === 'new'"
                                    placeholder="Contoh: Shift Tambahan Operasional Weekend"
                                    class="w-full text-xs md:text-sm rounded-xl border border-slate-300 px-3 py-2.5 focus:border-indigo-600 focus:ring-indigo-600 disabled:bg-slate-100 disabled:text-slate-400"
                                >
                            </div>

                            {{-- Pilihan Jangkauan & Departemen --}}
                            @if ($isGlobalManager)
                                <div class="space-y-2">
                                    <label class="block text-xs font-semibold text-slate-900">
                                        Jangkauan & Departemen: <span class="text-red-500">*</span>
                                    </label>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                        <label 
                                            class="flex items-center gap-2.5 p-2.5 rounded-xl border cursor-pointer transition text-xs"
                                            :class="broadcastScope === 'department' ? 'border-indigo-600 bg-indigo-600/5 font-semibold text-indigo-600' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                        >
                                            <input type="radio" name="broadcast_scope" value="department" x-model="broadcastScope" class="text-indigo-600 focus:ring-indigo-600">
                                            <div class="flex flex-col">
                                                <span class="flex items-center gap-1.5 font-medium">
                                                    <i data-lucide="building-2" class="h-3.5 w-3.5"></i>
                                                    Departemen Tertentu
                                                </span>
                                                <span class="text-[10px] text-slate-500 font-normal">Hanya staf departemen terpilih</span>
                                            </div>
                                        </label>

                                        <label 
                                            class="flex items-center gap-2.5 p-2.5 rounded-xl border cursor-pointer transition text-xs"
                                            :class="broadcastScope === 'global' ? 'border-purple-600 bg-purple-50 font-semibold text-purple-700' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                        >
                                            <input type="radio" name="broadcast_scope" value="global" x-model="broadcastScope" class="text-purple-600 focus:ring-purple-500">
                                            <div class="flex flex-col">
                                                <span class="flex items-center gap-1.5 font-medium">
                                                    <i data-lucide="globe" class="h-3.5 w-3.5 text-purple-600"></i>
                                                    Global Broadcast
                                                </span>
                                                <span class="text-[10px] text-purple-600/80 font-normal">Semua karyawan perusahaan</span>
                                            </div>
                                        </label>
                                    </div>

                                    {{-- Dropdown Pilih Departemen Spesifik --}}
                                    <div x-show="broadcastScope === 'department'" class="pt-1">
                                        <label for="department_id" class="block text-[11px] font-medium text-slate-600 mb-1">
                                            Pilih Departemen:
                                        </label>
                                        <select 
                                            id="department_id" 
                                            name="department_id" 
                                            x-model="selectedDepartmentId"
                                            :disabled="broadcastSource !== 'new' || broadcastScope === 'global'"
                                            :required="broadcastSource === 'new' && broadcastScope === 'department'"
                                            class="w-full text-xs md:text-sm rounded-xl border border-slate-300 px-3 py-2.5 focus:border-indigo-600 focus:ring-indigo-600 bg-white disabled:bg-slate-100 disabled:text-slate-400"
                                        >
                                            <option value="" disabled>-- Pilih Departemen --</option>
                                            @foreach ($departments as $dept)
                                                <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    {{-- Banner Informasi Global Broadcast --}}
                                    <div x-show="broadcastScope === 'global'" class="bg-indigo-50/70 border border-indigo-200 rounded-xl p-3 text-xs text-indigo-900 space-y-1" style="display: none;">
                                        <div class="flex items-center gap-1.5 font-bold">
                                            <i data-lucide="globe" class="h-3.5 w-3.5 text-indigo-600"></i>
                                            <span>Shift Terbuka untuk Seluruh Departemen</span>
                                        </div>
                                        <p class="text-[11px] text-indigo-700">
                                            Shift ini akan dipublikasikan secara global dan dapat diklaim oleh semua karyawan aktif dari departemen apapun.
                                        </p>
                                        <input type="hidden" name="is_global_broadcast" value="1" :disabled="broadcastSource !== 'new' || broadcastScope !== 'global'">
                                        <input type="hidden" name="department_id" value="global" :disabled="broadcastSource !== 'new' || broadcastScope !== 'global'">
                                    </div>
                                </div>
                            @else
                                {{-- Manager Departemen: Terkunci ke Departemennya Sendiri --}}
                                <div>
                                    <label class="block text-xs font-semibold text-slate-900 mb-1.5">
                                        Departemen:
                                    </label>
                                    <div class="flex items-center justify-between px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-slate-700 text-xs">
                                        <div class="flex items-center gap-2">
                                            <i data-lucide="building-2" class="h-4 w-4 text-slate-400"></i>
                                            <span class="font-semibold">{{ $departments->firstWhere('id', auth()->user()->department_id)?->name ?? 'Departemen Anda' }}</span>
                                        </div>
                                        <span class="inline-flex items-center gap-1 text-[10px] text-slate-500 font-medium bg-white px-2 py-0.5 rounded-md border border-slate-200">
                                            <i data-lucide="lock" class="h-3 w-3 text-slate-400"></i>
                                            Terkunci
                                        </span>
                                    </div>
                                    <input type="hidden" name="department_id" value="{{ auth()->user()->department_id }}" :disabled="broadcastSource !== 'new'">
                                </div>
                            @endif

                            {{-- Template Shift (Opsional) --}}
                            <div>
                                <label for="template_id" class="block text-xs font-semibold text-slate-900 mb-1.5">
                                    Gunakan Jam dari Template (Opsional):
                                </label>
                                <select 
                                    id="template_id" 
                                    name="template_id" 
                                    x-model="selectedTemplateId"
                                    @change="onTemplateChange()"
                                    :disabled="broadcastSource !== 'new'"
                                    class="w-full text-xs md:text-sm rounded-xl border border-slate-300 px-3 py-2.5 focus:border-indigo-600 focus:ring-indigo-600 bg-white disabled:bg-slate-100 disabled:text-slate-400"
                                >
                                    <option value="">-- Atur Jam Manual --</option>
                                    @foreach ($templates as $tmpl)
                                        <option value="{{ $tmpl->id }}">
                                            {{ $tmpl->title }} ({{ substr($tmpl->start_time, 0, 5) }} - {{ substr($tmpl->end_time, 0, 5) }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- Waktu Mulai & Selesai --}}
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label for="start_time" class="block text-xs font-semibold text-slate-900 mb-1.5">
                                        Waktu Mulai: <span class="text-red-500">*</span>
                                    </label>
                                    <input 
                                        type="datetime-local" 
                                        id="start_time" 
                                        name="start_time" 
                                        x-model="startTime"
                                        :disabled="broadcastSource !== 'new'"
                                        :required="broadcastSource === 'new'"
                                        class="w-full text-xs md:text-sm rounded-xl border border-slate-300 px-3 py-2.5 focus:border-indigo-600 focus:ring-indigo-600 disabled:bg-slate-100 disabled:text-slate-400"
                                    >
                                </div>

                                <div>
                                    <label for="end_time" class="block text-xs font-semibold text-slate-900 mb-1.5">
                                        Waktu Selesai: <span class="text-red-500">*</span>
                                    </label>
                                    <input 
                                        type="datetime-local" 
                                        id="end_time" 
                                        name="end_time" 
                                        x-model="endTime"
                                        :disabled="broadcastSource !== 'new'"
                                        :required="broadcastSource === 'new'"
                                        class="w-full text-xs md:text-sm rounded-xl border border-slate-300 px-3 py-2.5 focus:border-indigo-600 focus:ring-indigo-600 disabled:bg-slate-100 disabled:text-slate-400"
                                    >
                                </div>
                            </div>

                            {{-- Kuota Slot --}}
                            <div>
                                <label for="quota" class="block text-xs font-semibold text-slate-900 mb-1.5">
                                    Kuota Staf Dibutuhkan: <span class="text-red-500">*</span>
                                </label>
                                <input 
                                    type="number" 
                                    id="quota" 
                                    name="quota" 
                                    min="1" 
                                    max="100" 
                                    value="{{ old('quota', 2) }}"
                                    :disabled="broadcastSource !== 'new'"
                                    :required="broadcastSource === 'new'"
                                    class="w-full text-xs md:text-sm rounded-xl border border-slate-300 px-3 py-2.5 focus:border-indigo-600 focus:ring-indigo-600 disabled:bg-slate-100 disabled:text-slate-400"
                                >
                            </div>

                            {{-- Hari Libur / Tanggal Merah --}}
                            <div class="flex items-center gap-2 pt-1">
                                <input 
                                    type="checkbox" 
                                    id="is_holiday" @checked(old('is_holiday'))
                                    name="is_holiday" 
                                    value="1" 
                                    :disabled="broadcastSource !== 'new'"
                                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600 disabled:bg-slate-100"
                                >
                                <label for="is_holiday" class="text-xs text-slate-500">
                                    Tandai sebagai hari libur / tanggal merah (tarif lembur)
                                </label>
                            </div>
                        </div>

                        {{-- ======================================================== --}}
                        {{-- FIELD BERSAMA: METODE ALOKASI KLAIM                      --}}
                        {{-- ======================================================== --}}
                        <div>
                            <label class="block text-xs font-bold text-slate-900 uppercase tracking-wider mb-2">
                                Metode Alokasi Klaim: <span class="text-red-500">*</span>
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3" x-data="{ mode: {{ Js::from((string) old('requires_approval', '0')) }} }">
                                <label 
                                    class="relative flex flex-col p-3.5 rounded-xl border cursor-pointer transition-all"
                                    :class="mode === '0' ? 'border-indigo-600 bg-indigo-600/5 font-semibold text-indigo-600 shadow-xs' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                >
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2">
                                            <i data-lucide="zap" class="h-4 w-4"></i>
                                            <span class="text-xs">Instant FCFS</span>
                                        </div>
                                        <input type="radio" name="requires_approval" value="0" x-model="mode" class="hidden">
                                        <span class="w-4 h-4 rounded-full border flex items-center justify-center"
                                              :class="mode === '0' ? 'border-indigo-600 bg-indigo-600' : 'border-slate-300'">
                                            <span class="w-1.5 h-1.5 rounded-full bg-white" x-show="mode === '0'"></span>
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 font-normal mt-1.5">Siapa cepat langsung otomatis masuk jadwal.</p>
                                </label>

                                <label 
                                    class="relative flex flex-col p-3.5 rounded-xl border cursor-pointer transition-all"
                                    :class="mode === '1' ? 'border-indigo-600 bg-indigo-600/5 font-semibold text-indigo-600 shadow-xs' : 'border-slate-200 text-slate-700 hover:bg-slate-50'"
                                >
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-2">
                                            <i data-lucide="shield-alert" class="h-4 w-4"></i>
                                            <span class="text-xs">Butuh Approval</span>
                                        </div>
                                        <input type="radio" name="requires_approval" value="1" x-model="mode" class="hidden">
                                        <span class="w-4 h-4 rounded-full border flex items-center justify-center"
                                              :class="mode === '1' ? 'border-indigo-600 bg-indigo-600' : 'border-slate-300'">
                                            <span class="w-1.5 h-1.5 rounded-full bg-white" x-show="mode === '1'"></span>
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 font-normal mt-1.5">Klaim ditampung & dipilih manual manajer.</p>
                                </label>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
                            <button 
                                type="button" 
                                @click="showBroadcastModal = false"
                                class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-700 hover:bg-slate-100 transition"
                            >
                                Batal
                            </button>
                            <button 
                                type="submit" 
                                class="px-5 py-2.5 rounded-xl text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs transition"
                            >
                                Publikasikan Sekarang
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- MODAL TOLAK KLAIM DENGAN ALASAN --}}
        <div 
            x-show="showRejectModal" 
            class="fixed inset-0 z-50 overflow-y-auto" 
            style="display: none;"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
        >
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs" @click="closeRejectModal()"></div>

            <div class="relative min-h-screen flex items-center justify-center p-4">
                <div class="relative bg-white rounded-xl max-w-md w-full p-6 shadow-xl border border-slate-200 space-y-5">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2.5 text-red-600">
                            <div class="p-2.5 rounded-xl bg-red-50 text-red-600">
                                <i data-lucide="alert-triangle" class="h-5 w-5"></i>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Tolak Klaim Shift</h3>
                                <p class="text-xs text-slate-500">Konfirmasi penolakan klaim staf</p>
                            </div>
                        </div>
                        <button type="button" @click="closeRejectModal()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition">
                            <i data-lucide="x" class="h-5 w-5"></i>
                        </button>
                    </div>

                    <form method="POST" :action="rejectActionUrl" class="space-y-4">
                        @csrf

                        <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 text-xs space-y-1">
                            <p class="text-slate-500">Staf: <span class="font-bold text-slate-900" x-text="rejectEmployeeName"></span></p>
                            <p class="text-slate-500">Shift: <span class="font-semibold text-slate-900" x-text="rejectShiftTitle"></span></p>
                        </div>

                        <div>
                            <label for="rejection_reason" class="block text-xs font-bold text-slate-900 uppercase tracking-wider mb-1.5">
                                Alasan Penolakan <span class="text-slate-400 font-normal lowercase">(opsional)</span>
                            </label>
                            <textarea 
                                id="rejection_reason" 
                                name="rejection_reason" 
                                rows="3" 
                                maxlength="255"
                                x-model="rejectionReason"
                                placeholder="Contoh: Jadwal bertabrakan dengan shift lain atau kuota staf terpenuhi..."
                                class="w-full text-xs rounded-xl border border-slate-300 focus:border-indigo-600 focus:ring-indigo-600 p-3 text-slate-900 placeholder:text-slate-400 resize-none"
                            ></textarea>
                            <p class="text-[11px] text-slate-400 text-right mt-1">Maksimal 255 karakter</p>
                        </div>

                        <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
                            <button 
                                type="button" 
                                @click="closeRejectModal()"
                                class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-700 hover:bg-slate-100 transition"
                            >
                                Batal
                            </button>
                            <button 
                                type="submit" 
                                class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl text-xs font-semibold text-white bg-red-600 hover:bg-red-700 shadow-xs transition"
                            >
                                <i data-lucide="x" class="h-3.5 w-3.5"></i>
                                Konfirmasi Tolak
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.lucide) window.lucide.createIcons();
        });
    </script>
    @endpush
</x-app-layout>
