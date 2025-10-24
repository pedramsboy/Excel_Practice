<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database;
use PDO;
use App\Services\LoggerService;

class ExcelImportRepository
{
    public function __construct(
        private Database $database,
        private LoggerService $logger
    ) {}

    public function createImport(array $importData): string
    {
        try {
            $sql = 'INSERT INTO excel_imports 
                    (file_name, file_path, file_size, total_rows, status, imported_data) 
                    VALUES (:file_name, :file_path, :file_size, :total_rows, :status, :imported_data)';

            $pdo = $this->database->getConnection();
            $stmt = $pdo->prepare($sql);

            $stmt->bindValue(':file_name', $importData['file_name'], PDO::PARAM_STR);
            $stmt->bindValue(':file_path', $importData['file_path'], PDO::PARAM_STR);
            $stmt->bindValue(':file_size', $importData['file_size'], PDO::PARAM_INT);
            $stmt->bindValue(':total_rows', $importData['total_rows'], PDO::PARAM_INT);
            $stmt->bindValue(':status', $importData['status'] ?? 'pending', PDO::PARAM_STR);
            $stmt->bindValue(':imported_data',
                json_encode($importData['imported_data'] ?? []),
                PDO::PARAM_STR
            );

            $stmt->execute();

            $id = $pdo->lastInsertId();

            $this->logger->info('Excel import created', [
                'import_id' => $id,
                'file_name' => $importData['file_name'],
                'total_rows' => $importData['total_rows']
            ], 'excel_import');

            return $id;

        } catch (\PDOException $e) {
            $this->logger->error('Failed to create excel import', [
                'error' => $e->getMessage(),
                'data' => $importData
            ], 'excel_import');
            throw $e;
        }
    }

    public function updateImportStatus(int $importId, string $status, ?string $error = null): bool
    {
        try {
            $sql = 'UPDATE excel_imports 
                    SET status = :status, 
                        error_message = :error_message,
                        updated_at = CURRENT_TIMESTAMP 
                    WHERE id = :id';

            $pdo = $this->database->getConnection();
            $stmt = $pdo->prepare($sql);

            $stmt->bindValue(':status', $status, PDO::PARAM_STR);
            $stmt->bindValue(':error_message', $error, PDO::PARAM_STR);
            $stmt->bindValue(':id', $importId, PDO::PARAM_INT);

            $result = $stmt->execute();

            $this->logger->info('Excel import status updated', [
                'import_id' => $importId,
                'status' => $status,
                'error' => $error
            ], 'excel_import');

            return $result;

        } catch (\PDOException $e) {
            $this->logger->error('Failed to update import status', [
                'import_id' => $importId,
                'error' => $e->getMessage()
            ], 'excel_import');
            throw $e;
        }
    }

    public function updateProcessedRows(int $importId, int $processedRows): bool
    {
        try {
            $sql = 'UPDATE excel_imports 
                    SET processed_rows = :processed_rows,
                        updated_at = CURRENT_TIMESTAMP 
                    WHERE id = :id';

            $pdo = $this->database->getConnection();
            $stmt = $pdo->prepare($sql);

            $stmt->bindValue(':processed_rows', $processedRows, PDO::PARAM_INT);
            $stmt->bindValue(':id', $importId, PDO::PARAM_INT);

            return $stmt->execute();

        } catch (\PDOException $e) {
            $this->logger->error('Failed to update processed rows', [
                'import_id' => $importId,
                'error' => $e->getMessage()
            ], 'excel_import');
            throw $e;
        }
    }

    public function insertExcelData(int $importId, array $rows): bool
    {
        try {
            $pdo = $this->database->getConnection();

            // Use transaction for better performance with large datasets
            $pdo->beginTransaction();

            $sql = 'INSERT INTO excel_data (import_id, row_index, data) 
                    VALUES (:import_id, :row_index, :data)';

            $stmt = $pdo->prepare($sql);

            foreach ($rows as $rowIndex => $rowData) {
                $stmt->bindValue(':import_id', $importId, PDO::PARAM_INT);
                $stmt->bindValue(':row_index', $rowIndex, PDO::PARAM_INT);
                $stmt->bindValue(':data', json_encode($rowData), PDO::PARAM_STR);
                $stmt->execute();
            }

            $pdo->commit();

            $this->logger->debug('Excel data inserted', [
                'import_id' => $importId,
                'rows_count' => count($rows)
            ], 'excel_import');

            return true;

        } catch (\PDOException $e) {
            $pdo->rollBack();
            $this->logger->error('Failed to insert excel data', [
                'import_id' => $importId,
                'error' => $e->getMessage(),
                'rows_count' => count($rows)
            ], 'excel_import');
            throw $e;
        }
    }

    public function getImportById(int $importId): ?array
    {
        try {
            $sql = 'SELECT * FROM excel_imports WHERE id = :id';
            $pdo = $this->database->getConnection();
            $stmt = $pdo->prepare($sql);
            $stmt->bindValue(':id', $importId, PDO::PARAM_INT);
            $stmt->execute();

            $result = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($result && $result['imported_data']) {
                $result['imported_data'] = json_decode($result['imported_data'], true);
            }

            return $result ?: null;

        } catch (\PDOException $e) {
            $this->logger->error('Failed to get import by ID', [
                'import_id' => $importId,
                'error' => $e->getMessage()
            ], 'excel_import');
            throw $e;
        }
    }

    public function getExcelDataByImportId(int $importId, int $limit = 1000, int $offset = 0): array
    {
        try {
            $sql = 'SELECT * FROM excel_data 
                    WHERE import_id = :import_id 
                    ORDER BY row_index 
                    LIMIT :limit OFFSET :offset';

            $pdo = $this->database->getConnection();
            $stmt = $pdo->prepare($sql);
            $stmt->bindValue(':import_id', $importId, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Decode JSON data
            foreach ($results as &$result) {
                if ($result['data']) {
                    $result['data'] = json_decode($result['data'], true);
                }
            }

            return $results;

        } catch (\PDOException $e) {
            $this->logger->error('Failed to get excel data', [
                'import_id' => $importId,
                'error' => $e->getMessage()
            ], 'excel_import');
            throw $e;
        }
    }

    public function getPendingImports(): array
    {
        try {
            $sql = 'SELECT * FROM excel_imports 
                    WHERE status IN ("pending", "processing")
                    ORDER BY created_at ASC';

            $pdo = $this->database->getConnection();
            $stmt = $pdo->query($sql);

            $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($results as &$result) {
                if ($result['imported_data']) {
                    $result['imported_data'] = json_decode($result['imported_data'], true);
                }
            }

            return $results;

        } catch (\PDOException $e) {
            $this->logger->error('Failed to get pending imports', [
                'error' => $e->getMessage()
            ], 'excel_import');
            throw $e;
        }
    }
}

