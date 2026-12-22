<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Queue\SerializesModels;

class FormA3Mail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $namaKontingen,
        public string $excelPath,
        public string $excelFilename,
        // Lampiran lain dalam email yang sama, mis. file anggota tim estafet:
        // [['path' => '/.../file.xlsx', 'nama' => 'file.xlsx'], ...]
        public array $lampiranTambahan = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '[FORM A3] Data Lomba - ' . $this->namaKontingen,
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: '<p>Yth. Panitia POSSI Jawa Timur,</p>
<p>Berikut terlampir data FORM A3 lomba finswimming dari kontingen <strong>' . e($this->namaKontingen) . '</strong>.</p>
<p>File Excel ini siap untuk diolah lebih lanjut.</p>'
                . ($this->lampiranTambahan ? '<p>Terlampir juga file <strong>anggota tim estafet</strong> (file terpisah).</p>' : '')
                . '<p>Terima kasih.</p>',
        );
    }

    public function attachments(): array
    {
        $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        $hasil = [Attachment::fromPath($this->excelPath)->as($this->excelFilename)->withMime($mime)];
        foreach ($this->lampiranTambahan as $l) {
            $hasil[] = Attachment::fromPath($l['path'])->as($l['nama'])->withMime($mime);
        }

        return $hasil;
    }
}
