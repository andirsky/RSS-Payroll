<?php

namespace App\Services;

use App\Models\PayoutItem;
use App\Models\PayrollItem;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Membuat file transfer gaji/THR sesuai format yang selama ini diunggah ke internet banking:
 * - MANDIRI: sheet "INPUT TRANSACTION HERE" (header baris 11-14, data mulai baris 19).
 * - BNI: CSV BNI Direct (baris info file, baris "P", lalu satu baris per penerima).
 * - BRI: xlsx 3 kolom REKENING | NOMINAL | EMAIL.
 *
 * Penerima bisa berupa gaji (PayrollItem) atau THR dan kompensasi (PayoutItem); keduanya menyediakan toBankTransfer().
 */
class BankExportService
{
    public const BANKS = ['Mandiri' => 'Mandiri', 'BRI' => 'BRI', 'BNI' => 'BNI Direct'];

    /**
     * @param  Collection<int, PayrollItem|PayoutItem>  $items
     * @return array{filename: string, content: string}
     */
    public function export(string $bank, Collection $items, CarbonInterface $transferDate, string $title): array
    {
        if ($items->isEmpty()) {
            throw new RuntimeException('Tidak ada penerima '.self::BANKS[$bank].' pada penggajian ini.');
        }

        /** @var Collection<int, array{account_number: string, name: string, amount: int, remark: string}> $transfers */
        $transfers = $items->map(fn ($item) => $item->toBankTransfer())->values();

        $file = match ($bank) {
            'Mandiri' => ['filename' => "$title - Mandiri.xlsx", 'content' => $this->mandiri($transfers, $transferDate)],
            'BNI' => ['filename' => "$title - BNI.csv", 'content' => $this->bni($transfers, $transferDate, $title)],
            'BRI' => ['filename' => "$title - BRI.xlsx", 'content' => $this->bri($transfers)],
        };

        return $file;
    }

    /** @param  Collection<int, array{account_number: string, name: string, amount: int, remark: string}>  $transfers */
    private function mandiri(Collection $transfers, CarbonInterface $transferDate): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle('INPUT TRANSACTION HERE');

        $sheet->setCellValue('B10', 'HEADER');
        $sheet->fromArray(['Transfer Date', 'Debit Account No.'], null, 'B11');
        $sheet->fromArray(['X(8)', 'X(40)'], null, 'B12');
        $sheet->fromArray(['yyyymmdd', 'Numeric Only'], null, 'B13');
        $sheet->setCellValueExplicit('B14', $transferDate->format('Ymd'), DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C14', (string) Setting::get('debit_account_mandiri'), DataType::TYPE_STRING);

        $sheet->setCellValue('B15', 'RECORDS');
        $sheet->fromArray([
            'No.', 'Transfer Method', 'Destination Acc No.', 'Transfer Currency', 'Transfer Amount',
            'Destination Acc Name', 'Destination Acc Address', 'Destination Bank Code', 'Charge Instruction',
            'Transaction Reference', 'Remark', 'Beneficiary Notification E-mail', 'Remittance Code',
            'Remittance Information', 'Sender to Receiver Code', 'Sender to Receiver Information',
            'Purpose of Transaction', 'Beneficiary Type', 'Does Beneficiary reside in Indonesia?',
            'Is Beneficiary a Citizen of Indonesia?', 'Is Remitter identical to Beneficiary?',
            'Is Remitter affiliated with Beneficiary?',
        ], null, 'A16');
        $sheet->fromArray(['X(9)', 'X(35)', 'X(3)', 'X(18.2)', 'X(70)', 'X(105)', 'X(11)', 'X(3)', 'X(19)', 'X(200)',
            'X(100)', 'X(3)', 'X(140)', 'X(3)', 'X(140)', 'X(4)', '1 to 3', 'Y or N', 'Y or N', 'Y or N', 'Y or N'], null, 'B17');

        $email = (string) Setting::get('bank_notification_email');
        $row = 19;
        foreach ($transfers as $index => $transfer) {
            $sheet->setCellValue("A$row", $index + 1);
            $sheet->setCellValue("B$row", 'In-House');
            $sheet->setCellValueExplicit("C$row", $transfer['account_number'], DataType::TYPE_STRING);
            $sheet->setCellValue("D$row", 'IDR');
            $sheet->setCellValue("E$row", $transfer['amount']);
            $sheet->setCellValue("F$row", $this->cleanName($transfer['name'], 70));
            $sheet->setCellValue("K$row", $transfer['remark']);
            $sheet->setCellValue("L$row", $email);
            $row++;
        }

        return $this->xlsxToString($spreadsheet);
    }

    /** @param  Collection<int, array{account_number: string, name: string, amount: int, remark: string}>  $transfers */
    private function bni(Collection $transfers, CarbonInterface $transferDate, string $title): string
    {
        $email = (string) Setting::get('bank_notification_email');
        $pad = fn (array $fields) => implode(',', array_pad($fields, 20, ''));

        $lines = [
            $pad([now()->format('d/m/Y H.i.s'), $transfers->count() + 1, $this->cleanName($title, 100)]),
            $pad(['P', $transferDate->format('Ymd'), (string) Setting::get('debit_account_bni'),
                $transfers->count(), $transfers->sum('amount')]),
        ];

        foreach ($transfers as $transfer) {
            $remark = $this->cleanName($transfer['remark'], 40);
            $fields = array_fill(0, 20, '');
            [$fields[0], $fields[1], $fields[2], $fields[3], $fields[4]] = [
                $transfer['account_number'], $this->cleanName($transfer['name'], 70), $transfer['amount'], $remark, $remark,
            ];
            [$fields[16], $fields[17], $fields[19]] = ['Y', $email, 'N'];
            $lines[] = implode(',', $fields);
        }

        return implode("\r\n", $lines)."\r\n";
    }

    /** @param  Collection<int, array{account_number: string, name: string, amount: int, remark: string}>  $transfers */
    private function bri(Collection $transfers): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle('Template Data Rekening Kredit M');
        $sheet->fromArray(['REKENING', 'NOMINAL', 'EMAIL'], null, 'A1');

        $email = (string) Setting::get('bank_notification_email');
        $row = 2;
        foreach ($transfers as $transfer) {
            $sheet->setCellValueExplicit("A$row", $transfer['account_number'], DataType::TYPE_STRING);
            $sheet->setCellValue("B$row", $transfer['amount']);
            $sheet->setCellValue("C$row", $email);
            $row++;
        }

        return $this->xlsxToString($spreadsheet);
    }

    /** Koma dan karakter aneh merusak format CSV/upload bank. */
    private function cleanName(string $value, int $maxLength): string
    {
        return mb_substr(Str::squish(preg_replace('/[^\pL\pN .\-\/]/u', ' ', $value)), 0, $maxLength);
    }

    private function xlsxToString(Spreadsheet $spreadsheet): string
    {
        ob_start();
        (new Xlsx($spreadsheet))->save('php://output');

        return (string) ob_get_clean();
    }
}
