<?php

namespace App\Support;

class IssueTemplates
{
    /** @return array{title: string, explanation: string, suggested_fix: string, expected: string, actual: string} */
    public static function for(string $type, array $raw): array
    {
        $detail = is_array($raw['detail'] ?? null) ? $raw['detail'] : [];
        $status = isset($raw['status']) ? (int) $raw['status'] : (isset($detail['status']) ? (int) $detail['status'] : null);
        $actual = $status !== null ? "Status HTTP {$status}." : (string) ($raw['message'] ?? 'Hasil aktual tidak tersedia.');

        return match ($type) {
            'broken_link' => [
                'title' => 'Link rusak'.(isset($detail['link_text']) && $detail['link_text'] !== '' ? ': '.mb_substr((string) $detail['link_text'], 0, 120) : ''),
                'explanation' => isset($detail['link_text']) && $detail['link_text'] !== ''
                    ? "Link ‘{$detail['link_text']}’ tidak dapat dibuka atau tujuan mengembalikan error."
                    : 'Link tidak dapat dibuka atau tujuan mengembalikan error.',
                'suggested_fix' => 'Periksa route atau slug tujuan. Jika halaman sudah dipindah, perbarui href atau tambahkan redirect 301.',
                'expected' => 'Status HTTP 2xx atau 3xx dan tujuan dapat dibuka.',
                'actual' => $actual,
            ],
            'console_error' => [
                'title' => ($detail['level'] ?? 'error') === 'warning' ? 'Peringatan JavaScript' : 'Error JavaScript di console',
                'explanation' => ($detail['level'] ?? 'error') === 'warning'
                    ? 'Browser mencatat peringatan JavaScript yang mungkin menandakan perilaku halaman tidak sesuai.'
                    : 'JavaScript pada halaman menghasilkan error yang dapat mengganggu interaksi atau fitur.',
                'suggested_fix' => 'Periksa pesan console dan stack trace. Perbaiki kode pada sumber error lalu verifikasi interaksi terkait.',
                'expected' => 'Tidak ada error atau peringatan JavaScript yang mengganggu fungsi halaman.',
                'actual' => (string) ($raw['message'] ?? 'Browser mencatat masalah JavaScript.'),
            ],
            'failed_request' => [
                'title' => 'Request gagal dimuat',
                'explanation' => 'Browser gagal memuat resource atau request mengembalikan status error.',
                'suggested_fix' => 'Periksa URL resource, koneksi, aturan akses, dan log server untuk mengetahui penyebab request gagal.',
                'expected' => 'Resource berhasil dimuat dengan status HTTP di bawah 400.',
                'actual' => $actual !== '' ? $actual : (string) ($raw['message'] ?? 'Request gagal dimuat.'),
            ],
            'http_error' => [
                'title' => 'Halaman mengembalikan HTTP error',
                'explanation' => 'Halaman yang diuji mengembalikan status HTTP error sehingga konten yang diharapkan mungkin tidak tersedia.',
                'suggested_fix' => 'Periksa route, handler, dependensi backend, dan log server untuk status HTTP tersebut.',
                'expected' => 'Halaman utama atau tujuan navigasi mengembalikan status HTTP 2xx.',
                'actual' => $actual,
            ],
            'redirect_loop' => [
                'title' => 'Redirect berulang tanpa tujuan akhir',
                'explanation' => 'Navigasi melewati terlalu banyak redirect atau kembali berulang ke URL sebelumnya.',
                'suggested_fix' => 'Periksa konfigurasi redirect, canonical URL, autentikasi, dan protokol HTTP/HTTPS agar rantai redirect berakhir.',
                'expected' => 'Redirect berakhir pada halaman yang dapat diakses.',
                'actual' => (string) ($raw['message'] ?? 'Rantai redirect tidak mencapai halaman akhir.'),
            ],
            default => throw new \InvalidArgumentException('Jenis issue tidak didukung.'),
        };
    }
}
