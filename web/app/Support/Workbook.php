<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

final class Workbook
{
    /** Setiap lembar berisi [judul kolom, baris data, indeks kolom teks mulai 0]. */
    public function export(string $filename, array $sheets, ?string $caption = null): StreamedResponse
    {
        return response()->streamDownload(function () use ($sheets, $caption) {
            $book = new Spreadsheet;
            $book->getProperties()->setCreator(config('school.name'))->setTitle($caption ?? config('app.name'));
            $first = true;
            foreach ($sheets as $title => $spec) {
                [$headers,$rows] = $spec;
                $textColumns = $spec[2] ?? [];
                $sheet = $first ? $book->getActiveSheet() : $book->createSheet();
                $first = false;
                $sheet->setTitle(mb_substr($title, 0, 31));
                $last = Coordinate::stringFromColumnIndex(count($headers));
                $head = $caption ? 3 : 1;
                if ($caption) {
                    $sheet->setCellValueExplicit('A1', config('school.name'), DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit('A2', $caption, DataType::TYPE_STRING);
                    if ($last !== 'A') {
                        $sheet->mergeCells("A1:{$last}1");
                        $sheet->mergeCells("A2:{$last}2");
                    }
                    $sheet->getStyle('A1')->getFont()->setSize(15)->setBold(true);
                }
                $widths = [];
                foreach ($headers as $col => $label) {
                    $letter = Coordinate::stringFromColumnIndex($col + 1);
                    $sheet->setCellValueExplicit($letter.$head, $label, DataType::TYPE_STRING);
                    $widths[$col] = min(52, max(mb_strwidth($label) + 6, match (true) {
                        $label === 'Indikator' => 29,
                        $label === 'Hasil' && count($headers) === 2 => 51,
                        preg_match('/^(waktu|hadir|tanggal)/i', $label) === 1 => 24,
                        preg_match('/nama|pelajaran|judul|materi|jawaban|soal|uraian|pembahasan|kesalahan|alasan|catatan|pengawas|distribusi/i', $label) === 1 => 32,
                        default => 15,
                    }));
                    if (in_array($col, $textColumns, true)) {
                        $sheet->getStyle($letter.'1:'.$letter.'1048576')->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
                    }
                }
                $sheet->getStyle("A{$head}:{$last}{$head}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => ltrim(config('school.primary'), '#')]],
                    'alignment' => ['vertical' => 'center'],
                ]);
                $sheet->getRowDimension($head)->setRowHeight(23);
                $sheet->freezePane('A'.($head + 1));
                $line = $head;
                foreach ($rows as $row) {
                    $line++;
                    $height = 1;
                    foreach (array_values((array) $row) as $index => $value) {
                        if ($value === null) {
                            continue;
                        }
                        $cell = Coordinate::stringFromColumnIndex($index + 1).$line;
                        $numeric = ! in_array($index, $textColumns, true) && (is_int($value) || is_float($value));
                        $sheet->setCellValueExplicit($cell, $numeric ? $value : (string) $value, $numeric ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                        if ($caption && ! $numeric) {
                            // Ukur sambil menulis agar tidak perlu membaca ulang seluruh lembar.
                            $text = (string) $value;
                            $size = mb_strwidth($text);
                            $widths[$index] = min(52, max($widths[$index], $size + 3));
                            if ($size > 49 || str_contains($text, "\n")) {
                                $sheet->getStyle($cell)->getAlignment()->setWrapText(true)->setVertical('center');
                                $lines = array_sum(array_map(fn ($part) => max(1, (int) ceil(mb_strwidth($part) / 43)), explode("\n", $text)));
                                $height = max($height, $lines);
                            }
                        }
                        if ($numeric && is_float($value)) {
                            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('0.00');
                        }
                    }
                    if ($caption && $height > 1) {
                        $sheet->getRowDimension($line)->setRowHeight(min(400, 17 * $height));
                    }
                }
                foreach ($widths as $index => $width) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
                }
                if ($caption) {
                    $sheet->getStyle('A1:A2')->getAlignment()->setWrapText(true)->setVertical('center');
                    $sheet->getStyle('A1')->getFont()->getColor()->setRGB(ltrim(config('school.primary'), '#'));
                    $chars = max(15, (int) (array_sum($widths) * 0.85));
                    $sheet->getRowDimension(1)->setRowHeight(min(400, 24 * max(1, ceil(mb_strwidth(config('school.name')) * 1.5 / $chars))));
                    $sheet->getRowDimension(2)->setRowHeight(min(400, 21 * max(1, ceil(mb_strwidth($caption) / $chars))));
                }
                $sheet->setAutoFilter("A{$head}:{$last}".max($line, $head + 1));
                $wide = $caption && count($headers) > 15;
                $paper = $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)
                    ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth($wide ? 3 : 1)
                    ->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(1, $head);
                if ($wide) {
                    $paper->setColumnsToRepeatAtLeftByStartAndEnd('A', 'D');
                }
                if ($caption) {
                    $paper->setPrintArea("A1:{$last}{$line}");
                }
                $sheet->getHeaderFooter()->setOddFooter('&L'.str_replace('&', '&&', config('school.name')).'&R&P / &N');
            }
            $book->setActiveSheetIndex(0);
            (new Xlsx($book))->setPreCalculateFormulas(false)->save('php://output');
            $book->disconnectWorksheets();
        }, $filename.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store, private']);
    }

    public function csv(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            $write = static function ($row) use ($stream) {
                $safe = array_map(static function ($value) {
                    if (is_string($value) && preg_match('/^(?:[\s\p{C}]*[=+\-@＝＋－＠]|[\x09\x0D\x0A])/u', $value)) {
                        return "'".$value;
                    }

                    return $value;
                }, (array) $row);
                fputcsv($stream, $safe, ',', '"', '');
            };
            $write($headers);
            foreach ($rows as $row) {
                $write($row);
            }
            fclose($stream);
        }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function read(UploadedFile $file, array $headers, int $max = 2000): array
    {
        try {
            $ext = strtolower($file->getClientOriginalExtension());
            if (! $file->isValid() || $file->getSize() > 5242880 || ! in_array($ext, ['csv', 'xlsx'], true)) {
                $this->invalid('Gunakan XLSX atau CSV maksimal 5 MB.');
            }
            $raw = $ext === 'csv' ? $this->readCsv($file, $max) : $this->readExcel($file, $max, count($headers));
            $actual = array_map(fn ($v) => mb_strtolower(trim((string) $v)), array_shift($raw) ?? []);
            while (end($actual) === '') {
                array_pop($actual);
            }
            if ($actual !== $headers) {
                $this->invalid('Judul dan urutan kolom harus sesuai templat. Unduh templat terbaru.');
            }
            $rows = [];
            foreach ($raw as $key => $cells) {
                $cells = array_map(fn ($value) => trim((string) $value), $cells);
                if (! count(array_filter($cells, fn ($v) => $v !== ''))) {
                    continue;
                }
                if (count($cells) > count($headers)) {
                    $this->invalid('Ada kolom berlebih pada baris '.($key + 2).'.');
                }
                foreach ($cells as $value) {
                    if (! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0") || strlen($value) > 32000) {
                        $this->invalid('Gunakan teks UTF-8 dan batasi panjang setiap sel.');
                    }
                }
                $rows[$key + 2] = array_combine($headers, array_pad($cells, count($headers), ''));
            }
            if (! $rows) {
                $this->invalid('Berkas tidak memuat baris data.');
            }

            return $rows;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            $this->invalid('Berkas tidak dapat dibaca. Gunakan templat tanpa rumus, makro, atau kata sandi.');
        }
    }

    private function readCsv(UploadedFile $file, int $max): array
    {
        $stream = fopen($file->getRealPath(), 'rb');
        $first = fgets($stream);
        if ($first === false) {
            $this->invalid('Berkas kosong.');
        }
        $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        rewind($stream);
        if (fread($stream, 3) !== "\xEF\xBB\xBF") {
            rewind($stream);
        }
        $rows = [];
        while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
            if (count($rows) > $max) {
                $this->invalid("Maksimal $max baris per berkas.");
            }
            $rows[] = $cells;
        }
        fclose($stream);

        return $rows;
    }

    private function readExcel(UploadedFile $file, int $max, int $columns): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getRealPath()) !== true || $zip->numFiles > 150) {
            $this->invalid('Struktur XLSX tidak didukung.');
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $part = $zip->statIndex($i);
            $total += $part['size'];
            if ($total > 24 * 1024 * 1024 || preg_match('~(vbaProject|externalLinks|oleObject|embeddings|xl/media/|\.\.)~i', $part['name'])) {
                $this->invalid('XLSX terlalu besar atau memuat objek eksternal.');
            }
            if (str_ends_with($part['name'], '.rels') && preg_match('/TargetMode\s*=\s*["\']External/i', $zip->getFromIndex($i))) {
                $this->invalid('Hapus tautan eksternal dari XLSX.');
            }
        }
        $zip->close();
        $reader = new XlsxReader;
        $sheets = $reader->listWorksheetInfo($file->getRealPath());
        if (count($sheets) !== 1 || $sheets[0]['totalRows'] > $max + 1 || $sheets[0]['totalColumns'] > $columns) {
            $this->invalid("Gunakan satu lembar dengan maksimal $max baris dan kolom sesuai templat.");
        }
        $reader->setReadEmptyCells(false);
        $book = $reader->load($file->getRealPath());
        $sheet = $book->getSheet(0);
        $rows = [];
        foreach ($sheet->getRowIterator() as $row) {
            $values = [];
            foreach ($row->getCellIterator('A', Coordinate::stringFromColumnIndex($columns)) as $cell) {
                if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                    $this->invalid('Hapus rumus di sel '.$cell->getCoordinate().'.');
                }
                $values[] = $cell->getDataType() === DataType::TYPE_NUMERIC ? $cell->getFormattedValue() : (string) $cell->getValue();
            }
            $rows[] = $values;
        }
        $book->disconnectWorksheets();

        return $rows;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
