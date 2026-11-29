<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Rekap Tugas - LearnPoint</title>

    <style>
        @page {
            size: A4 landscape;
            margin: 22px 28px 25px 28px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
            color: #1e293b;
            margin: 0;
        }

        .header {
            text-align: center;
            margin-bottom: 10px;
        }

        .header h2 {
            font-size: 14px;
            margin: 0 0 3px 0;
            font-weight: bold;
            letter-spacing: 0.5px;
        }

        .header p {
            font-size: 9px;
            margin: 2px 0;
            color: #475569;
        }

        .header-line {
            border-top: 3px solid #1e293b;
            border-bottom: 1px solid #1e293b;
            height: 5px;
            margin: 9px 0 12px 0;
        }

        .report-title {
            text-align: center;
            margin-bottom: 12px;
        }

        .report-title h3 {
            font-size: 13px;
            margin: 0 0 4px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .report-title p {
            margin: 0;
            font-size: 9px;
            color: #64748b;
        }

        .info-table {
            width: 100%;
            margin-bottom: 10px;
            border-collapse: collapse;
        }

        .info-table td {
            padding: 4px 5px;
            vertical-align: top;
        }

        .info-label {
            width: 105px;
            font-weight: bold;
            color: #334155;
        }

        .info-separator {
            width: 10px;
        }

        .summary-title {
            font-size: 10px;
            font-weight: bold;
            margin: 10px 0 6px 0;
            text-transform: uppercase;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        .summary-table td {
            border: 1px solid #cbd5e1;
            padding: 7px 8px;
            text-align: center;
        }

        .summary-label {
            font-size: 8px;
            color: #64748b;
            margin-bottom: 4px;
        }

        .summary-value {
            font-size: 13px;
            font-weight: bold;
            color: #1e293b;
        }

        .table-title {
            font-size: 10px;
            font-weight: bold;
            margin: 10px 0 6px 0;
            text-transform: uppercase;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .data-table thead {
            display: table-header-group;
        }

        .data-table th {
            background-color: #e8eef6;
            color: #1e293b;
            font-weight: bold;
            text-align: center;
            padding: 7px 5px;
            border: 1px solid #94a3b8;
            font-size: 9px;
        }

        .data-table td {
            padding: 6px 5px;
            border: 1px solid #cbd5e1;
            font-size: 9px;
            vertical-align: middle;
            word-wrap: break-word;
        }

        .text-center {
            text-align: center;
        }

        .text-left {
            text-align: left;
        }

        .status {
            font-weight: bold;
            text-align: center;
        }

        .footer {
            margin-top: 14px;
            padding-top: 7px;
            border-top: 1px solid #cbd5e1;
            font-size: 8px;
            color: #64748b;
        }

        .footer-left {
            text-align: left;
        }

        .footer-right {
            text-align: right;
        }

        .footer-table {
            width: 100%;
            border-collapse: collapse;
        }

        .empty {
            text-align: center;
            padding: 15px;
            color: #64748b;
        }
    </style>
</head>

<body @if(!empty($autoPrint)) onload="window.print()" @endif>

    {{-- DATA CADANGAN AGAR VARIABEL TIDAK UNDEFINED --}}
    @php
        $daftarSiswa = collect($daftarSiswa ?? []);

        // Mengambil nilai siswa yang sudah tersedia.
        $nilaiSiswa = $daftarSiswa
            ->map(function ($siswa) {
                $nilai = data_get($siswa, 'nilai');

                return is_numeric($nilai) ? (float) $nilai : null;
            })
            ->filter(fn ($nilai) => $nilai !== null)
            ->values();

        // Total seluruh siswa dalam daftar.
        $totalSiswa = $totalSiswa ?? $daftarSiswa->count();

        // Jumlah siswa yang sudah mengumpulkan.
        $sudahKumpul = $sudahKumpul ?? $daftarSiswa
            ->filter(fn ($siswa) => !empty(data_get($siswa, 'pengumpulan_id')))
            ->count();

        // Jumlah siswa yang belum mengumpulkan.
        $belumKumpul = $belumKumpul ?? max(0, $totalSiswa - $sudahKumpul);

        // Jumlah siswa yang sudah memperoleh nilai.
        $sudahDinilai = $sudahDinilai ?? $nilaiSiswa->count();

        // Jumlah pengumpulan yang belum mendapatkan nilai.
        $perluDiperiksa = $perluDiperiksa ?? $daftarSiswa
            ->filter(function ($siswa) {
                return !empty(data_get($siswa, 'pengumpulan_id'))
                    && data_get($siswa, 'nilai') === null;
            })
            ->count();

        // Statistik nilai.
        $rataRata = $rataRata ?? (
            $nilaiSiswa->isNotEmpty()
                ? $nilaiSiswa->avg()
                : null
        );

        $nilaiTertinggi = $nilaiTertinggi ?? (
            $nilaiSiswa->isNotEmpty()
                ? $nilaiSiswa->max()
                : null
        );

        $nilaiTerendah = $nilaiTerendah ?? (
            $nilaiSiswa->isNotEmpty()
                ? $nilaiSiswa->min()
                : null
        );
    @endphp

    {{-- HEADER --}}
    <div class="header">
        <h2>SISTEM E-LEARNING SEKOLAH — LEARNPOINT</h2>

        <p>
            {{ $tugas->tipe === 'pilihan_ganda'
                ? 'Laporan Hasil Pengerjaan Pilihan Ganda Siswa'
                : 'Laporan Pengumpulan dan Penilaian Tugas Siswa' }}
        </p>

        <p>Dokumen Rekapitulasi Akademik</p>
    </div>

    <div class="header-line"></div>

    {{-- JUDUL LAPORAN --}}
    <div class="report-title">
        <h3>
            {{ $tugas->tipe === 'pilihan_ganda'
                ? 'Rekap Hasil Pengerjaan Pilihan Ganda'
                : 'Rekap Pengumpulan dan Penilaian Tugas' }}
        </h3>

        <p>
            Dicetak pada:
            {{ now()->locale('id')->translatedFormat('d F Y') }},
            {{ now()->format('H:i') }} WIB
        </p>
    </div>

    {{-- INFORMASI TUGAS --}}
    <table class="info-table">
        <tr>
            <td class="info-label">Nama Tugas</td>
            <td class="info-separator">:</td>
            <td>{{ $tugas->judul ?? '-' }}</td>

            <td class="info-label">Mata Pelajaran</td>
            <td class="info-separator">:</td>
            <td>
                {{ $tugas->pengampuKelas?->guruMapel?->mapel?->nama_mapel ?? '-' }}
            </td>
        </tr>

        <tr>
            <td class="info-label">Kelas</td>
            <td class="info-separator">:</td>
            <td>
                {{ $tugas->pengampuKelas?->kelas?->nama_kelas ?? '-' }}
            </td>

            <td class="info-label">Jenis Tugas</td>
            <td class="info-separator">:</td>
            <td>
                {{ $tugas->tipe === 'pilihan_ganda' ? 'Pilihan Ganda' : 'Pengumpulan File' }}
            </td>
        </tr>

        <tr>
            <td class="info-label">Deadline</td>
            <td class="info-separator">:</td>
            <td>
                {{ $tugas->deadline
                    ? \Carbon\Carbon::parse($tugas->deadline)->locale('id')->translatedFormat('d F Y, H:i') . ' WIB'
                    : '-' }}
            </td>

            <td class="info-label">Total Siswa</td>
            <td class="info-separator">:</td>
            <td>{{ $totalSiswa }} siswa</td>
        </tr>
    </table>

    {{-- RINGKASAN --}}
    <div class="summary-title">
        {{ $tugas->tipe === 'pilihan_ganda'
            ? 'Ringkasan Hasil Pengerjaan'
            : 'Ringkasan Pengumpulan' }}
    </div>

    <table class="summary-table">
        <tr>
            <td>
                <div class="summary-label">Total Siswa</div>
                <div class="summary-value">{{ $totalSiswa }}</div>
            </td>

            <td>
                <div class="summary-label">
                    {{ $tugas->tipe === 'pilihan_ganda'
                        ? 'Sudah Mengerjakan'
                        : 'Sudah Kumpul' }}
                </div>
                <div class="summary-value">{{ $sudahKumpul }}</div>
            </td>

            <td>
                <div class="summary-label">
                    {{ $tugas->tipe === 'pilihan_ganda'
                        ? 'Belum Mengerjakan'
                        : 'Belum Kumpul' }}
                </div>
                <div class="summary-value">{{ $belumKumpul }}</div>
            </td>

            <td>
                <div class="summary-label">
                    {{ $tugas->tipe === 'pilihan_ganda'
                        ? 'Dinilai Otomatis'
                        : 'Sudah Dinilai' }}
                </div>
                <div class="summary-value">{{ $sudahDinilai }}</div>
            </td>

            {{-- Khusus Tugas Upload --}}
            @if ($tugas->tipe !== 'pilihan_ganda')
                <td>
                    <div class="summary-label">Perlu Diperiksa</div>
                    <div class="summary-value">{{ $perluDiperiksa }}</div>
                </td>
            @endif

            <td>
                <div class="summary-label">Rata-rata Nilai</div>
                <div class="summary-value">
                    {{ $rataRata !== null
                        ? number_format($rataRata, 2, ',', '.')
                        : '-' }}
                </div>
            </td>
        </tr>
    </table>

    {{-- STATISTIK NILAI --}}
    <div class="summary-title">
        {{ $tugas->tipe === 'pilihan_ganda'
            ? 'Statistik Nilai Hasil Otomatis'
            : 'Statistik Nilai Siswa' }}
    </div>

    <table class="summary-table">
        <tr>
            <td>
                <div class="summary-label">Nilai Tertinggi</div>
                <div class="summary-value">
                    {{ $nilaiTertinggi !== null
                        ? number_format($nilaiTertinggi, 2, ',', '.')
                        : '-' }}
                </div>
            </td>

            <td>
                <div class="summary-label">Nilai Terendah</div>
                <div class="summary-value">
                    {{ $nilaiTerendah !== null
                        ? number_format($nilaiTerendah, 2, ',', '.')
                        : '-' }}
                </div>
            </td>

            <td>
                <div class="summary-label">
                    {{ $tugas->tipe === 'pilihan_ganda'
                        ? 'Siswa Mendapat Nilai'
                        : 'Jumlah Siswa Dinilai' }}
                </div>
                <div class="summary-value">{{ $sudahDinilai }}</div>
            </td>
        </tr>
    </table>

    {{-- TABEL SISWA --}}
    <div class="table-title">
        {{ $tugas->tipe === 'pilihan_ganda'
            ? 'Daftar Hasil Pengerjaan Siswa'
            : 'Daftar Pengumpulan Tugas Siswa' }}
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 4%;">No</th>
                <th style="width: 13%;">NIS</th>
                <th style="width: 25%;">Nama Siswa</th>
                <th style="width: 17%;">
                    {{ $tugas->tipe === 'pilihan_ganda'
                        ? 'Waktu Pengerjaan'
                        : 'Waktu Pengumpulan' }}
                </th>
                <th style="width: 13%;">Ketepatan</th>
                <th style="width: 10%;">
                    {{ $tugas->tipe === 'pilihan_ganda'
                        ? 'Nilai Otomatis'
                        : 'Nilai Guru' }}
                </th>
                <th style="width: 18%;">
                    {{ $tugas->tipe === 'pilihan_ganda'
                        ? 'Status Pengerjaan'
                        : 'Status Penilaian' }}
                </th>
            </tr>
        </thead>

        <tbody>
            @forelse ($daftarSiswa as $index => $siswa)
                <tr>
                    <td class="text-center">{{ $index + 1 }}</td>

                    <td class="text-center">
                        {{ $siswa['nis'] ?? '-' }}
                    </td>

                    <td class="text-left">
                        {{ $siswa['nama'] ?? '-' }}
                    </td>

                    <td class="text-center">
                        {{ $siswa['waktu_raw'] ?? '-' }}
                    </td>

                    {{-- STATUS KETEPATAN --}}
                    <td class="status">
                        @if (empty($siswa['pengumpulan_id']))
                            -
                        @elseif (!empty($siswa['terlambat']))
                            Terlambat
                        @else
                            Tepat Waktu
                        @endif
                    </td>

                    {{-- NILAI --}}
                    <td class="text-center">
                        {{ ($siswa['nilai'] ?? null) !== null
                            ? number_format($siswa['nilai'], 2, ',', '.')
                            : '-' }}
                    </td>

                    {{-- STATUS --}}
                    <td class="status">
                        @if ($tugas->tipe === 'pilihan_ganda')
                            @if (empty($siswa['pengumpulan_id']))
                                Belum Mengerjakan
                            @elseif (($siswa['nilai'] ?? null) !== null)
                                Dinilai Otomatis
                            @else
                                Belum Tersedia
                            @endif
                        @else
                            {{ $siswa['status_penilaian'] ?? '-' }}
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="empty">
                        Belum terdapat data siswa pada kelas ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{-- FOOTER --}}
    <div class="footer">
        <table class="footer-table">
            <tr>
                <td class="footer-left">
                    Dokumen ini dihasilkan secara otomatis melalui LearnPoint.
                </td>

                <td class="footer-right">
                    {{ $tugas->tipe === 'pilihan_ganda'
                        ? 'Rekap Hasil Pilihan Ganda — ' . $tugas->judul
                        : 'Rekap Pengumpulan Tugas — ' . $tugas->judul }}
                </td>
            </tr>
        </table>

        <p>
            @if ($tugas->tipe === 'pilihan_ganda')
                Keterangan: Nilai pilihan ganda dihitung secara otomatis oleh sistem
                berdasarkan jawaban siswa dan kunci jawaban yang telah ditentukan.
            @else
                Keterangan: Status "Perlu Diperiksa" menandakan siswa telah mengumpulkan
                tugas namun belum memperoleh nilai dari guru.
            @endif
        </p>
    </div>

</body>

</html>