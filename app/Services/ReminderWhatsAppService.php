<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\CustomerRepository;
use App\Repositories\ReminderRepository;
use App\Repositories\VehicleRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class ReminderWhatsAppService
{
    private const OPERATION = 'pengingat.konfirmasi';
    private const CONTEXT_LIFETIME = 1800;
    private const STALE = 'Data pengingat sudah berubah atau konteks kedaluwarsa.';

    private readonly ReminderService $reminders;
    private readonly ReminderRepository $repository;
    private readonly PersistentIdempotencyService $idempotency;

    public function __construct(private readonly PDO $pdo, private readonly string $secret)
    {
        $this->reminders = new ReminderService($pdo);
        $this->repository = new ReminderRepository($pdo);
        $this->idempotency = new PersistentIdempotencyService($pdo);
    }

    public function preview(int $user, array $input): array
    {
        self::requireFields($input, ['id_jadwal']);
        $id = TransactionInput::positiveInt($input['id_jadwal'] ?? null, 'id_jadwal');
        $now = self::now();
        $candidate = $this->reminders->eligibleReminder($id, $now);
        if ($candidate === null) {
            throw new TransactionProblem(409, 'Jadwal ini sudah tidak memenuhi syarat untuk pengingat WhatsApp.');
        }
        $message = self::message($candidate);
        $key = $this->idempotency->issue(self::OPERATION, $user);
        return ['pengingat' => $candidate, 'pesan' => $message,
            'konteks' => $this->signature($candidate, $message, $user, $now->getTimestamp() + self::CONTEXT_LIFETIME, $key, 'preview')];
    }

    public function open(int $user, array $input): array
    {
        self::requireFields($input, ['id_jadwal', 'konteks']);
        $id = TransactionInput::positiveInt($input['id_jadwal'] ?? null, 'id_jadwal');
        $context = self::contextInput($input);
        [$expires, $key] = explode('.', $context);
        [$candidate, $message] = $this->verify($id, $context, $user, self::now(), $key, 'preview');
        if ($this->idempotency->status(self::OPERATION, $user, $key)['status'] !== 'belum_tercatat') {
            throw new TransactionProblem(409, 'Konfirmasi ini sudah ditutup. Buka preview baru untuk pengiriman berikutnya.');
        }
        return ['url' => WhatsAppClickToChat::url($candidate['no_whatsapp'], $message), 'kunci' => $key,
            'konteks' => $this->signature($candidate, $message, $user, (int) $expires, $key, 'konfirmasi')];
    }

    public function confirm(int $user, mixed $key, array $input): array
    {
        self::requireFields($input, ['id_jadwal', 'konteks', 'dikirim', 'keterangan']);
        $id = TransactionInput::positiveInt($input['id_jadwal'] ?? null, 'id_jadwal');
        $context = self::contextInput($input);
        if (($input['dikirim'] ?? null) !== true) {
            throw TransactionInput::invalid('dikirim', 'Nyatakan bahwa pesan telah dikirim melalui WhatsApp.');
        }
        $note = TransactionInput::text($input['keterangan'] ?? '', 'keterangan', 500);
        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $note)) {
            throw TransactionInput::invalid('keterangan', 'Keterangan memuat karakter kontrol yang tidak valid.');
        }

        return $this->idempotency->execute(self::OPERATION, $user, $key, [$id, $context, $note],
            function () use ($id, $context, $user, $key, $note): array {
                $this->lockContext($id);
                $now = self::now();
                [$candidate, $message] = $this->verify($id, $context, $user, $now, $key, 'konfirmasi');
                $date = $now->format('Y-m-d H:i:s');
                $history = $this->repository->insertHistory($id, $user, $candidate['no_whatsapp'], $message,
                    $date, $note === '' ? null : $note);
                return ['id_transaksi' => $candidate['id_transaksi'],
                    'hasil' => ['id_pengingat' => $history, 'id_jadwal' => $id, 'tanggal_kirim' => $date]];
            });
    }

    public function recovery(int $user, mixed $key, array $input): array
    {
        self::requireFields($input, ['tutup']);
        $retire = $input['tutup'] ?? false;
        if (!is_bool($retire)) {
            throw TransactionInput::invalid('tutup', 'Pilihan pemulihan tidak valid.');
        }
        return $retire ? $this->idempotency->retire(self::OPERATION, $user, $key)
            : $this->idempotency->status(self::OPERATION, $user, $key);
    }

    private function lockContext(int $id): void
    {
        // Idempotensi sudah mengunci administrator dan kunci operasi. Ikuti urutan completion
        // serta transfer: transaksi asal, pelanggan, kendaraan, lalu jadwal.
        $source = $this->repository->lockSource($id);
        if ($source === null || $source['id_pelanggan'] === null || $source['id_kendaraan'] === null) {
            throw self::stale(true);
        }
        (new CustomerRepository($this->pdo))->find((int) $source['id_pelanggan'], true);
        (new VehicleRepository($this->pdo))->lock((int) $source['id_kendaraan']);
        $this->repository->lockSchedule($id);
    }

    /** @return array{array, string} */
    private function verify(int $id, string $context, int $user, DateTimeImmutable $now, string $key, string $phase): array
    {
        $expires = (int) strstr($context, '.', true);
        $candidate = $this->reminders->eligibleReminder($id, $now);
        if ($expires <= $now->getTimestamp() || $candidate === null) {
            throw self::stale($phase === 'konfirmasi');
        }
        $message = self::message($candidate);
        if (!hash_equals($this->signature($candidate, $message, $user, $expires, $key, $phase), $context)) {
            throw self::stale($phase === 'konfirmasi');
        }
        return [$candidate, $message];
    }

    private function signature(array $candidate, string $message, int $user, int $expires, string $key, string $phase): string
    {
        $payload = [$phase, $user, $expires, $key, $candidate['id_jadwal'], $candidate['id_transaksi'],
            $candidate['id_kendaraan'], $candidate['id_pemilik_sekarang'], $candidate['no_whatsapp'],
            $candidate['tanggal_selesai'], $candidate['tanggal_servis_berikutnya'],
            $candidate['merek'], $candidate['model'], $message];
        return $expires . '.' . $key . '.' . hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), $this->secret);
    }

    private static function message(array $candidate): string
    {
        $target = new DateTimeImmutable($candidate['tanggal_servis_berikutnya'], new DateTimeZone('Asia/Jakarta'));
        return 'Halo ' . $candidate['nama_pemilik_sekarang'] . ', kami dari Total Motor Service 2 mengingatkan jadwal servis kendaraan '
            . $candidate['merek'] . ' ' . $candidate['model'] . ' dengan nomor polisi '
            . $candidate['no_polisi'] . ' pada ' . $target->format('d/m/Y') . '. Terima kasih.';
    }

    private static function contextInput(array $input): string
    {
        $context = $input['konteks'] ?? null;
        if (!is_string($context) || !preg_match('/\A[0-9]{10,12}\.[a-f0-9]{64}\.[a-f0-9]{64}\z/', $context)) {
            throw TransactionInput::invalid('konteks', 'Gunakan konteks pengingat yang diterbitkan server.');
        }
        return $context;
    }

    private static function requireFields(array $input, array $allowed): void
    {
        if (array_diff(array_keys($input), $allowed) !== []) {
            throw new TransactionProblem(422, 'Isi permintaan pengingat memuat kolom yang tidak didukung.');
        }
    }

    private static function stale(bool $confirmation): TransactionProblem
    {
        $instruction = $confirmation
            ? 'Riwayat tidak dicatat. Pesan yang sudah dikirim tetap ada di WhatsApp.'
            : 'Buka preview baru untuk memeriksa data terkini.';
        return new TransactionProblem(409, self::STALE . ' ' . $instruction, ['konteks' => 'usang']);
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    }
}
