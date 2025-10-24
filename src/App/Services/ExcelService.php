<?php

declare(strict_types=1);

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use App\Services\ChunkReadFilter;


class ExcelService
{
    private LoggerService $logger;
    private const CHUNK_SIZE = 500; // Reduced chunk size for better memory management

    public function __construct(LoggerService $logger)
    {
        $this->logger = $logger;
    }



//    public function readExcelFile(string $filePath): array
//    {
//        try {
//            $this->logger->info('Reading Excel file', ['file_path' => $filePath], 'excel_import');
//
//            // Identify the file type and create reader
//            $spreadsheet = IOFactory::load($filePath);
//            $worksheet = $spreadsheet->getActiveSheet();
//
//            // Convert worksheet to array (more efficient)
//            $dataArray = $worksheet->toArray();
//
//            if (empty($dataArray)) {
//                return [
//                    'headers' => [],
//                    'data' => [],
//                    'total_rows' => 0
//                ];
//            }
//
//            // First row is headers
//            $headers = [];
//            foreach ($dataArray[0] as $index => $header) {
//                $headers[$index] = $header ?: "Column_" . ($index + 1);
//            }
//
//            // Process data rows
//            $data = [];
//            for ($i = 1; $i < count($dataArray); $i++) {
//                $rowData = [];
//                $isEmptyRow = true;
//
//                foreach ($dataArray[$i] as $colIndex => $cellValue) {
//                    $cellValue = $this->cleanCellValue($cellValue);
//                    $headerName = $headers[$colIndex] ?? "Column_" . ($colIndex + 1);
//                    $rowData[$headerName] = $cellValue;
//
//                    if (!empty($cellValue)) {
//                        $isEmptyRow = false;
//                    }
//                }
//
//                if (!$isEmptyRow) {
//                    $data[] = $rowData;
//                }
//            }
//
//            $this->logger->info('Excel file read successfully', [
//                'total_rows' => count($data),
//                'headers' => array_values($headers)
//            ], 'excel_import');
//
//            return [
//                'headers' => array_values($headers),
//                'data' => $data,
//                'total_rows' => count($data)
//            ];
//
//        } catch (\Exception $e) {
//            $this->logger->error('Failed to read Excel file', [
//                'file_path' => $filePath,
//                'error' => $e->getMessage()
//            ], 'excel_import');
//            throw new \RuntimeException("Failed to read Excel file: " . $e->getMessage());
//        }
//    }
//
//    private function cleanCellValue($value)
//    {
//        if ($value === null) {
//            return '';
//        }
//
//        // Convert to string and trim
//        $value = trim((string)$value);
//
//        // Handle dates and numbers appropriately
//        if (is_numeric($value) && strlen($value) > 1 && $value[0] !== '0') {
//            // Return as float if it's a number
//            return (float)$value;
//        }
//
//        return $value;
//    }


    /**
     * Most memory-efficient method: Read file in chunks using read filter
     */
    public function readExcelFileInChunks(string $filePath, callable $chunkCallback): array
    {
        try {
            $this->logger->info('Reading Excel file in optimized chunks', ['file_path' => $filePath], 'excel_import');

            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);

            // First, get basic file info without loading data
            $worksheetInfo = $reader->listWorksheetInfo($filePath);
            $sheetName = $worksheetInfo[0]['worksheetName'];
            $totalRows = $worksheetInfo[0]['totalRows'];
            $totalColumns = $worksheetInfo[0]['totalColumns'];

            $this->logger->debug('Excel file info', [
                'total_rows' => $totalRows,
                'total_columns' => $totalColumns,
                'sheet_name' => $sheetName
            ], 'excel_import');

            // Get headers from first row
            $headers = $this->getHeaders($reader, $filePath, $sheetName);

            $totalProcessed = 0;

            // Process file in chunks
            for ($startRow = 2; $startRow <= $totalRows; $startRow += self::CHUNK_SIZE) {
                $endRow = min($startRow + self::CHUNK_SIZE - 1, $totalRows);

                $this->logger->debug('Processing chunk', [
                    'start_row' => $startRow,
                    'end_row' => $endRow,
                    'chunk_size' => self::CHUNK_SIZE
                ], 'excel_import');

                // Read chunk with filter
                $chunkFilter = new ChunkReadFilter($startRow, $endRow);
                $reader->setReadFilter($chunkFilter);

                $spreadsheet = $reader->load($filePath);
                $worksheet = $spreadsheet->getActiveSheet();

                $chunkData = $worksheet->toArray(null, true, true, false);

                // Process chunk data
                $processedChunkData = [];
                foreach ($chunkData as $rowIndex => $rowData) {
                    $actualRowNumber = $startRow + $rowIndex - 1; // Calculate actual row number

                    $rowProcessed = [];
                    $isEmptyRow = true;

                    foreach ($rowData as $colIndex => $cellValue) {
                        $cellValue = $this->cleanCellValue($cellValue);
                        $headerName = $headers[$colIndex] ?? "Column_" . ($colIndex + 1);
                        $rowProcessed[$headerName] = $cellValue;

                        if (!empty($cellValue)) {
                            $isEmptyRow = false;
                        }
                    }

                    if (!$isEmptyRow) {
                        $processedChunkData[] = $rowProcessed;
                        $totalProcessed++;
                    }
                }

                // Callback with chunk data
                if (!empty($processedChunkData)) {
                    $chunkCallback($processedChunkData, $totalProcessed, $totalRows);
                }

                // Clean up memory aggressively
                $spreadsheet->disconnectWorksheets();
                unset($spreadsheet, $worksheet, $chunkData, $processedChunkData);
                gc_collect_cycles();
            }

            unset($reader);

            $this->logger->info('Excel file processed successfully with chunk reading', [
                'total_processed' => $totalProcessed,
                'total_rows' => $totalRows
            ], 'excel_import');

            return [
                'headers' => $headers,
                'total_rows' => $totalProcessed
            ];

        } catch (\Exception $e) {
            $this->logger->error('Failed to read Excel file with chunk reading', [
                'file_path' => $filePath,
                'error' => $e->getMessage()
            ], 'excel_import');
            throw new \RuntimeException("Failed to read Excel file: " . $e->getMessage());
        }
    }

    /**
     * Get headers from first row only
     */
    private function getHeaders($reader, string $filePath, string $sheetName): array
    {
        $headerFilter = new ChunkReadFilter(1, 1); // Only read first row
        $reader->setReadFilter($headerFilter);

        $spreadsheet = $reader->load($filePath);
        $worksheet = $spreadsheet->getActiveSheet();

        $headerData = $worksheet->toArray(null, true, true, false);
        $headers = [];

        if (!empty($headerData[0])) {
            foreach ($headerData[0] as $index => $header) {
                $headers[$index] = $this->cleanCellValue($header) ?: "Column_" . ($index + 1);
            }
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet, $worksheet, $headerData);

        return $headers;
    }

    /**
     * Fallback method for smaller files
     */
    public function readExcelFile(string $filePath): array
    {
        try {
            $this->logger->info('Reading Excel file (standard method)', ['file_path' => $filePath], 'excel_import');

            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);

            $spreadsheet = $reader->load($filePath);
            $worksheet = $spreadsheet->getActiveSheet();

            $dataArray = $worksheet->toArray();

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet, $reader, $worksheet);

            if (empty($dataArray)) {
                return [
                    'headers' => [],
                    'data' => [],
                    'total_rows' => 0
                ];
            }

            $headers = [];
            foreach ($dataArray[0] as $index => $header) {
                $headers[$index] = $this->cleanCellValue($header) ?: "Column_" . ($index + 1);
            }

            $data = [];
            for ($i = 1; $i < count($dataArray); $i++) {
                $rowData = [];
                $isEmptyRow = true;

                foreach ($dataArray[$i] as $colIndex => $cellValue) {
                    $cellValue = $this->cleanCellValue($cellValue);
                    $headerName = $headers[$colIndex] ?? "Column_" . ($colIndex + 1);
                    $rowData[$headerName] = $cellValue;

                    if (!empty($cellValue)) {
                        $isEmptyRow = false;
                    }
                }

                if (!$isEmptyRow) {
                    $data[] = $rowData;
                }

                unset($dataArray[$i]);

                if ($i % 50 === 0) {
                    gc_collect_cycles();
                }
            }

            unset($dataArray);

            $this->logger->info('Excel file read successfully', [
                'total_rows' => count($data),
                'headers' => array_values($headers)
            ], 'excel_import');

            return [
                'headers' => array_values($headers),
                'data' => $data,
                'total_rows' => count($data)
            ];

        } catch (\Exception $e) {
            $this->logger->error('Failed to read Excel file', [
                'file_path' => $filePath,
                'error' => $e->getMessage()
            ], 'excel_import');
            throw new \RuntimeException("Failed to read Excel file: " . $e->getMessage());
        }
    }

    private function cleanCellValue($value)
    {
        if ($value === null) {
            return '';
        }

        if (is_object($value) && method_exists($value, '__toString')) {
            $value = $value->__toString();
        }

        $value = trim((string)$value);

        if (is_numeric($value) && strlen($value) > 1 && $value[0] !== '0') {
            if (strpos($value, '.') !== false || strpos($value, 'e') !== false) {
                return (float)$value;
            }
            return (int)$value;
        }

        return $value;
    }
}

