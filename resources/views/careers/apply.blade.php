@extends('careers.layout')

@section('title', $vacancy->title)

@section('content')
    @if (session('career_applied'))
        <div class="card success" style="margin-top: 28px">
            <div class="check">✓</div>
            <h1 style="margin-top: 0">Lamaran terkirim</h1>
            <p class="intro" style="margin: 8px auto 20px; max-width: 520px">{{ $settings['success_message'] }}</p>
            <a href="{{ route('careers.index') }}">Lihat lowongan lain</a>
        </div>
    @else
        <h1>{{ $vacancy->title }}</h1>
        <div class="meta" style="margin-bottom: 22px">
            @if ($vacancy->department)<span class="chip">{{ $vacancy->department->name }}</span>@endif
            @if ($vacancy->employment_type)<span class="chip">{{ $vacancy->employment_type->getLabel() }}</span>@endif
            @if ($vacancy->location ?? $vacancy->branch?->name)<span class="chip">{{ $vacancy->location ?? $vacancy->branch?->name }}</span>@endif
            @if ($vacancy->closes_on)<span class="chip chip-gold">Ditutup {{ $vacancy->closes_on->translatedFormat('j F Y') }}</span>@endif
        </div>

        @if (filled($vacancy->description) || filled($vacancy->requirements))
            <div class="card" style="margin-bottom: 18px">
                @if (filled($vacancy->description))
                    <div class="section-title">Tugas</div>
                    <p class="text">{{ $vacancy->description }}</p>
                @endif
                @if (filled($vacancy->requirements))
                    <div class="section-title">Syarat</div>
                    <p class="text" style="margin-bottom: 0">{{ $vacancy->requirements }}</p>
                @endif
            </div>
        @endif

        <form class="card" method="POST" action="{{ route('careers.apply', $vacancy) }}" enctype="multipart/form-data" novalidate>
            @csrf
            @error('form')
                <div class="alert alert-danger">{{ $message }}</div>
            @enderror

            <div class="hp" aria-hidden="true"><label for="website">Website</label><input id="website" name="website" tabindex="-1" autocomplete="off"></div>

            <div class="section-title">Data diri</div>
            <div class="grid">
                <div class="full">
                    <label for="name">Nama lengkap <span class="req">*</span></label>
                    <input id="name" name="name" value="{{ old('name') }}" required maxlength="120" autocomplete="name">
                    @error('name')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="phone">No. HP / WhatsApp <span class="req">*</span></label>
                    <input id="phone" name="phone" type="tel" value="{{ old('phone') }}" required maxlength="20" autocomplete="tel" placeholder="0812 3456 7890">
                    @error('phone')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="email">Email <span class="req">*</span></label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="150" autocomplete="email">
                    @error('email')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="birth_date">Tanggal lahir <span class="req">*</span></label>
                    <input id="birth_date" name="birth_date" type="date" value="{{ old('birth_date') }}" required max="{{ now()->subYears(15)->toDateString() }}">
                    @error('birth_date')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="last_education">Pendidikan terakhir <span class="req">*</span></label>
                    <select id="last_education" name="last_education" required>
                        <option value="">Pilih…</option>
                        @foreach ($education as $value => $label)
                            <option value="{{ $value }}" @selected(old('last_education') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('last_education')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="full">
                    <label for="school_major">Jurusan <span class="opt">(boleh kosong)</span></label>
                    <input id="school_major" name="school_major" value="{{ old('school_major') }}" maxlength="150" placeholder="Contoh: Kimia, Teknik Mesin, Akuntansi">
                    @error('school_major')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="full">
                    <label for="address">Alamat tinggal sekarang <span class="req">*</span></label>
                    <textarea id="address" name="address" required maxlength="500" style="min-height: 80px">{{ old('address') }}</textarea>
                    @error('address')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="full">
                    <label for="experience">Pengalaman kerja <span class="opt">(boleh kosong)</span></label>
                    <textarea id="experience" name="experience" maxlength="3000" placeholder="Nama perusahaan, posisi, dan lama bekerja">{{ old('experience') }}</textarea>
                    @error('experience')<div class="error">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="divider"></div>
            <div class="section-title">Berkas</div>
            <div class="grid">
                <div>
                    <label for="cv">CV <span class="req">*</span></label>
                    <input id="cv" name="cv" type="file" accept=".pdf,.jpg,.jpeg,.png" required>
                    <div class="hint">PDF atau foto, paling besar 4 MB.</div>
                    @error('cv')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label for="other_file">Ijazah / sertifikat <span class="opt">(boleh kosong)</span></label>
                    <input id="other_file" name="other_file" type="file" accept=".pdf,.jpg,.jpeg,.png">
                    <div class="hint">PDF atau foto, paling besar 4 MB.</div>
                    @error('other_file')<div class="error">{{ $message }}</div>@enderror
                </div>
                <div class="full">
                    <label class="check-row"><input type="checkbox" name="consent" value="1" @checked(old('consent'))> Saya menyatakan data di atas benar dan setuju data ini dipakai {{ $company }} untuk proses rekrutmen.</label>
                    @error('consent')<div class="error">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="actions">
                <p class="privacy">Data lamaran hanya dilihat tim HRD {{ $company }}. Kami tidak memungut biaya apa pun dalam proses rekrutmen.</p>
                <button type="submit">Kirim lamaran</button>
            </div>
        </form>

        <a class="back" href="{{ route('careers.index') }}">← Semua lowongan</a>
    @endif
@endsection
