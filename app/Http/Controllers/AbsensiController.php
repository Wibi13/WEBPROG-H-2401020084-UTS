<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AbsensiController extends Controller
{
    private $file = 'absensi.json';

    private function ensureFile()
    {
        if (!Storage::exists($this->file)) {
            Storage::put($this->file, json_encode([]));
        }
    }

    private function getData(): array
    {
        $this->ensureFile();
        $raw = Storage::get($this->file);
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    private function saveData(array $data)
    {
        Storage::put($this->file, json_encode($data, JSON_PRETTY_PRINT));
    }

    // cek sudah check-in hari ini?
    private function hasCheckedInToday(array $data): bool
    {
        $today = now()->toDateString();
        foreach ($data as $row) {
            if ($row['tipe'] === 'Check In' && substr($row['waktu'], 0, 10) === $today) {
                return true;
            }
        }
        return false;
    }

    // cek sudah check-out setelah check-in hari ini?
    private function hasCheckedOutAfterLastCheckIn(array $data): bool
    {
        $today = now()->toDateString();
        $lastCheckInTime = null;

        foreach ($data as $row) {
            if ($row['tipe'] === 'Check In' && substr($row['waktu'], 0, 10) === $today) {
                $lastCheckInTime = $row['waktu'];
            }
        }

        if (!$lastCheckInTime) return false;

        foreach ($data as $row) {
            if ($row['tipe'] === 'Check Out' && $row['waktu'] >= $lastCheckInTime) {
                return true;
            }
        }

        return false;
    }

    public function index()
    {
        $data = $this->getData();

        $today = now()->toDateString();
        $checkedIn = $this->hasCheckedInToday($data);
        $checkedOut = $this->hasCheckedOutAfterLastCheckIn($data);

        // hitung total check in/out
        $totalIn = 0;
        $totalOut = 0;

        foreach ($data as $row) {
            if ($row['tipe'] === 'Check In') $totalIn++;
            if ($row['tipe'] === 'Check Out') $totalOut++;
        }

        return view('absensi', [
            'data' => $data,
            'checkedIn' => $checkedIn,
            'checkedOut' => $checkedOut,
            'totalIn' => $totalIn,
            'totalOut' => $totalOut,
        ]);
    }

    public function checkIn(Request $req)
    {
        $data = $this->getData();

        if ($this->hasCheckedInToday($data)) {
            return back()->with('error', 'Sudah Check In hari ini.');
        }

        $entry = [
            'tipe' => 'Check In',
            'waktu' => now()->toDateTimeString(),
        ];

        $data[] = $entry;
        $this->saveData($data);

        return back()->with('success', 'Berhasil Check In: ' . $entry['waktu']);
    }

    public function checkOut(Request $req)
    {
        $data = $this->getData();

        if (!$this->hasCheckedInToday($data)) {
            return back()->with('error', 'Belum Check In hari ini. Tidak bisa Check Out.');
        }

        if ($this->hasCheckedOutAfterLastCheckIn($data)) {
            return back()->with('error', 'Sudah Check Out setelah Check In hari ini.');
        }

        $entry = [
            'tipe' => 'Check Out',
            'waktu' => now()->toDateTimeString(),
        ];

        $data[] = $entry;
        $this->saveData($data);

        return back()->with('success', 'Berhasil Check Out: ' . $entry['waktu']);
    }

    public function reset()
    {
        $this->saveData([]);
        return back()->with('success', 'Riwayat absensi direset.');
    }

    public function export()
    {
        $this->ensureFile();

        $contents = Storage::get($this->file);
        $filename = 'absensi-' . now()->format('Ymd_His') . '.json';

        return response()->streamDownload(function () use ($contents) {
            echo $contents;
        }, $filename, [
            'Content-Type' => 'application/json',
        ]);
    }
}