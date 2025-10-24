<?php

declare(strict_types=1);

namespace App\Controllers;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use App\Repositories\ExcelImportRepository;
use App\Services\ExcelService;
use App\Services\ExcelFileService;
use App\Services\LoggerService;
const CHUNK_BUFFER_SIZE = 100; // Insert in batches of 100

class ExcelImportController
{
    public function __construct(
        private ExcelImportRepository $repository,
        private ExcelService $excelService,
        private ExcelFileService $fileService,
        private LoggerService $logger
    ) {}


    public function upload(Request $request, Response $response): Response
    {
//        $uploadedFiles = $request->getUploadedFiles();
//
//        if (empty($uploadedFiles['excel_file'])) {
//            $this->logger->warning('No Excel file provided for upload', [], 'excel_import');
//            $response->getBody()->write(json_encode([
//                'error' => 'No Excel file provided'
//            ]));
//            return $response->withStatus(422);
//        }
//
//        $uploadedFile = $uploadedFiles['excel_file'];
//
//        try {
//
//            $fileData = $this->fileService->handleUpload([
//                'name' => $uploadedFile->getClientFilename(),
//                'type' => $uploadedFile->getClientMediaType(),
//                'size' => $uploadedFile->getSize(),
//                'tmp_name' => $uploadedFile->getStream()->getMetadata('uri'),
//                'error' => $uploadedFile->getError()
//            ], 'excel_imports'); // Add subdirectory here
//
//            $this->logger->info('Excel file uploaded successfully', [
//                'file_name' => $fileData['file_name'],
//                'file_path' => $fileData['file_path']
//            ], 'excel_import');
//
//            // Read Excel file
//            $excelData = $this->excelService->readExcelFile(APP_ROOT . $fileData['file_path']);
//
//            // Create import record
//            $importId = $this->repository->createImport([
//                'file_name' => $fileData['file_name'],
//                'file_path' => $fileData['file_path'],
//                'file_size' => $fileData['file_size'],
//                'total_rows' => $excelData['total_rows'],
//                'status' => 'pending',
//                'imported_data' => [
//                    'headers' => $excelData['headers'],
//                    'columns_count' => count($excelData['headers']),
//                    'original_file_name' => $uploadedFile->getClientFilename()
//                ]
//            ]);
//
//            // Store Excel data in database
//            $this->repository->insertExcelData((int)$importId, $excelData['data']);
//
//            $this->logger->success('Excel import created successfully', [
//                'import_id' => $importId,
//                'total_rows' => $excelData['total_rows'],
//                'file_name' => $fileData['file_name']
//            ], 'excel_import');
//
//            $responseData = [
//                'message' => 'Excel file uploaded and queued for processing',
//                'import_id' => $importId,
//                'total_rows' => $excelData['total_rows'],
//                'headers' => $excelData['headers'],
//                'status' => 'pending'
//            ];
//
//            $response->getBody()->write(json_encode($responseData));
//            return $response->withStatus(202); // Accepted
//
//        } catch (\RuntimeException $e) {
//            $this->logger->error('Excel upload failed', [
//                'error' => $e->getMessage(),
//                'file_name' => $uploadedFile->getClientFilename()
//            ], 'excel_import');
//
//            $response->getBody()->write(json_encode([
//                'error' => $e->getMessage()
//            ]));
//            return $response->withStatus(422);
//        } catch (\Exception $e) {
//            $this->logger->error('Unexpected error during Excel upload', [
//                'error' => $e->getMessage(),
//                'trace' => $e->getTraceAsString()
//            ], 'excel_import');
//
//            $response->getBody()->write(json_encode([
//                'error' => 'Internal server error'
//            ]));
//            return $response->withStatus(500);
//        }


        $uploadedFiles = $request->getUploadedFiles();

        if (empty($uploadedFiles['excel_file'])) {
            $this->logger->warning('No Excel file provided for upload', [], 'excel_import');
            $response->getBody()->write(json_encode([
                'error' => 'No Excel file provided'
            ]));
            return $response->withStatus(422);
        }

        $uploadedFile = $uploadedFiles['excel_file'];

        try {
            // Handle file upload
            $fileData = $this->fileService->handleUpload([
                'name' => $uploadedFile->getClientFilename(),
                'type' => $uploadedFile->getClientMediaType(),
                'size' => $uploadedFile->getSize(),
                'tmp_name' => $uploadedFile->getStream()->getMetadata('uri'),
                'error' => $uploadedFile->getError()
            ]);

            $this->logger->info('Excel file uploaded successfully', [
                'file_name' => $fileData['file_name'],
                'file_path' => $fileData['file_path']
            ], 'excel_import');

            // Create import record first
            $importId = $this->repository->createImport([
                'file_name' => $fileData['file_name'],
                'file_path' => $fileData['file_path'],
                'file_size' => $fileData['file_size'],
                'total_rows' => 0,
                'status' => 'processing',
                'imported_data' => [
                    'original_file_name' => $uploadedFile->getClientFilename()
                ]
            ]);

            $totalProcessed = 0;
            $chunkBuffer = [];

            // Use the new chunk reading method
            $result = $this->excelService->readExcelFileInChunks(
                APP_ROOT . $fileData['file_path'],
                function(array $chunkData, int $processed, int $totalRows) use ($importId, &$totalProcessed, &$chunkBuffer) {
                    $totalProcessed = $processed;

                    // Add chunk data to buffer
                    $chunkBuffer = array_merge($chunkBuffer, $chunkData);

                    // Insert in chunks to reduce database operations
                    if (count($chunkBuffer) >= CHUNK_BUFFER_SIZE) {
                        $this->repository->insertExcelData((int)$importId, $chunkBuffer);
                        $this->repository->updateProcessedRows((int)$importId, $totalProcessed);
                        $chunkBuffer = []; // Clear buffer

                        $this->logger->debug('Inserted chunk to database', [
                            'import_id' => $importId,
                            'processed' => $totalProcessed,
                            'total_rows' => $totalRows
                        ], 'excel_import');
                    }
                }
            );

            // Insert any remaining rows in buffer
            if (!empty($chunkBuffer)) {
                $this->repository->insertExcelData((int)$importId, $chunkBuffer);
                $this->logger->debug('Inserted final chunk to database', [
                    'import_id' => $importId,
                    'rows_count' => count($chunkBuffer)
                ], 'excel_import');
            }

            // Update import with final totals
            $this->repository->updateImportStatus((int)$importId, 'completed');
            $this->repository->updateProcessedRows((int)$importId, $totalProcessed);

            $this->logger->success('Excel import completed successfully', [
                'import_id' => $importId,
                'total_rows' => $totalProcessed,
                'file_name' => $fileData['file_name']
            ], 'excel_import');

            $responseData = [
                'message' => 'Excel file uploaded and processed successfully',
                'import_id' => $importId,
                'total_rows' => $totalProcessed,
                'headers' => $result['headers'],
                'status' => 'completed'
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withStatus(202);

        } catch (\RuntimeException $e) {
            if (isset($importId)) {
                $this->repository->updateImportStatus((int)$importId, 'failed', $e->getMessage());
            }

            $this->logger->error('Excel upload failed', [
                'error' => $e->getMessage(),
                'file_name' => $uploadedFile->getClientFilename()
            ], 'excel_import');

            $response->getBody()->write(json_encode([
                'error' => $e->getMessage()
            ]));
            return $response->withStatus(422);
        } catch (\Exception $e) {
            if (isset($importId)) {
                $this->repository->updateImportStatus((int)$importId, 'failed', $e->getMessage());
            }

            $this->logger->error('Unexpected error during Excel upload', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], 'excel_import');

            $response->getBody()->write(json_encode([
                'error' => 'Internal server error: ' . $e->getMessage()
            ]));
            return $response->withStatus(500);
        }

    }

    public function getStatus(Request $request, Response $response, string $id): Response
    {
        try {
            $import = $this->repository->getImportById((int)$id);

            if (!$import) {
                $this->logger->warning('Import not found', ['import_id' => $id], 'excel_import');
                $response->getBody()->write(json_encode([
                    'error' => 'Import not found'
                ]));
                return $response->withStatus(404);
            }

            $responseData = [
                'import_id' => $import['id'],
                'file_name' => $import['file_name'],
                'status' => $import['status'],
                'total_rows' => $import['total_rows'],
                'processed_rows' => $import['processed_rows'],
                'progress' => $import['total_rows'] > 0 ?
                    round(($import['processed_rows'] / $import['total_rows']) * 100, 2) : 0,
                'error_message' => $import['error_message'],
                'created_at' => $import['created_at'],
                'updated_at' => $import['updated_at']
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response;

        } catch (\Exception $e) {
            $this->logger->error('Failed to get import status', [
                'import_id' => $id,
                'error' => $e->getMessage()
            ], 'excel_import');

            $response->getBody()->write(json_encode([
                'error' => 'Internal server error'
            ]));
            return $response->withStatus(500);
        }
    }

    public function getData(Request $request, Response $response, string $id): Response
    {
        $queryParams = $request->getQueryParams();
        $limit = min((int)($queryParams['limit'] ?? 100), 1000); // Max 1000 records
        $offset = (int)($queryParams['offset'] ?? 0);

        try {
            $import = $this->repository->getImportById((int)$id);

            if (!$import) {
                $response->getBody()->write(json_encode([
                    'error' => 'Import not found'
                ]));
                return $response->withStatus(404);
            }

            $data = $this->repository->getExcelDataByImportId((int)$id, $limit, $offset);

            $responseData = [
                'import_id' => $id,
                'file_name' => $import['file_name'],
                'status' => $import['status'],
                'data' => $data,
                'pagination' => [
                    'limit' => $limit,
                    'offset' => $offset,
                    'total_rows' => $import['total_rows']
                ]
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response;

        } catch (\Exception $e) {
            $this->logger->error('Failed to get import data', [
                'import_id' => $id,
                'error' => $e->getMessage()
            ], 'excel_import');

            $response->getBody()->write(json_encode([
                'error' => 'Internal server error'
            ]));
            return $response->withStatus(500);
        }
    }
}

