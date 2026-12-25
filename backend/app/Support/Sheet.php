<?php

namespace App\Support;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader;
use OpenSpout\Writer;

/** Reads and writes CSV and Excel files row by row. */
final class Sheet
{
    public static function read(string $path, string $ext, int $max = 20000): array
    {
        $reader = strtolower($ext) === 'xlsx' ? new Reader\XLSX\Reader : new Reader\CSV\Reader;
        $rows = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (is_float($v) ? rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') : trim((string) $v)), $row->toArray());
                    if (count($rows) > $max) {
                        throw new BusinessException("This file has more than $max rows. Please split it.");
                    }
                }
                break;
            }
        } catch (BusinessException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new BusinessException('We could not read this file. Save it as CSV or .xlsx and try again.');
        } finally {
            $reader->close();
        }

        return $rows;
    }

    /** @param iterable<array> $rows */
    public static function write(string $format, array $header, iterable $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kp');
        $w = $format === 'xlsx' ? new Writer\XLSX\Writer : new Writer\CSV\Writer;
        $w->openToFile($path);
        $w->addRow(Row::fromValues($header));
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues(array_map(fn ($v) => self::cell($v, $format), array_values($r))));
        }
        $w->close();

        return $path;
    }

    /** Numbers become real numbers in Excel; text that a spreadsheet would run as a formula is made inert. */
    private static function cell(mixed $v, string $format): mixed
    {
        if (is_string($v) && $format === 'xlsx' && preg_match('/^-?\d{1,13}\.\d+$/', $v)) {
            return (float) $v;
        }
        if (is_string($v) && $v !== '' && str_contains("=+-@\t\r", $v[0]) && ! is_numeric($v)) {
            return "'".$v;
        }

        return $v === null ? '' : $v;
    }
}
