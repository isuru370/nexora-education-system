<?php

namespace App\Services\Web\BulkSms;

use App\Services\SmsService;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use RuntimeException;
use Throwable;

/**
 * Bulk SMS: the mobile numbers in an uploaded Excel / CSV file (people who
 * are not in the system). The file is only read: it is not kept, and the
 * numbers are not saved anywhere.
 *
 * In each row the first cell that is a Sri Lankan mobile number is taken
 * (0771234567, 771234567, 94771234567, 077-123 4567 ...); the other columns
 * (e.g. a name) are ignored.
 */
class BulkSmsFileNumbers
{
    public const MAX_NUMBERS = 5000;

    /**
     * @return array{name:string, rows:int, numbers:array<int,string>, unique:int, invalid:int}
     */
    public function read(UploadedFile $file): array
    {
        try {
            $path = $file->getRealPath();
            $reader = IOFactory::createReaderForFile($path);
            if (strtolower($file->getClientOriginalExtension()) === 'csv' || $reader instanceof Csv) {
                $reader = new Csv();
            }
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
        } catch (Throwable $e) {
            throw new RuntimeException('The file could not be read. Use an Excel (.xlsx / .xls) or CSV file.');
        }

        $numbers = [];
        $rows = 0;
        $invalid = 0;

        foreach ($book->getAllSheets() as $sheet) {
            foreach ($sheet->toArray(null, false, false, false) as $index => $cells) {
                $filled = array_filter($cells, fn ($v) => $v !== null && trim((string) $v) !== '');
                if (!$filled) {
                    continue; // empty row
                }

                $number = '';
                foreach ($filled as $value) {
                    $number = SmsService::mobile(is_float($value) ? sprintf('%.0f', $value) : (string) $value);
                    if ($number !== '') {
                        break;
                    }
                }

                if ($number === '') {
                    // the first row is usually the heading (Name, Contact Number)
                    if ($index !== 0) {
                        $invalid++;
                    }
                    continue;
                }

                $rows++;
                $numbers[$number] = true;

                if (count($numbers) > self::MAX_NUMBERS) {
                    throw new RuntimeException('Too many numbers in the file (at most ' . self::MAX_NUMBERS . ').');
                }
            }
        }

        $book->disconnectWorksheets();

        return [
            'name' => mb_substr($file->getClientOriginalName(), 0, 80),
            'rows' => $rows,
            // array keys of digits become int in PHP: back to text
            'numbers' => array_map('strval', array_keys($numbers)),
            'unique' => count($numbers),
            'invalid' => $invalid,
        ];
    }
}
