<?php

declare(strict_types=1);

namespace App\Services;

class ExcelFileService
{
    private const UPLOAD_DIR = '/uploads/excel_imports/';
    private const MAX_FILE_SIZE = 50 * 1024 * 1024; // 50MB for Excel files

    // Allowed MIME types for Excel files
    private const ALLOWED_TYPES = [
        // Excel files
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-excel.sheet.macroEnabled.12',
        'application/vnd.ms-excel.sheet.binary.macroEnabled.12',

        // OpenDocument
        'application/vnd.oasis.opendocument.spreadsheet',

        // CSV files
        'text/csv',
        'text/plain',
        'text/x-csv',
        'application/csv',

        // Fallback types (some systems detect Excel files as these)
        'application/octet-stream',
        'application/vnd.ms-office',
    ];

    // Allowed file extensions
    private const ALLOWED_EXTENSIONS = ['xls', 'xlsx', 'csv', 'ods'];

    private LoggerService $logger;

    public function __construct(LoggerService $logger)
    {
        $this->logger = $logger;
        $this->createUploadDirectory();
    }

    private function createUploadDirectory(): void
    {
        $uploadPath = APP_ROOT . self::UPLOAD_DIR;
        if (!is_dir($uploadPath)) {
            mkdir($uploadPath, 0755, true);
            $this->logger->info('Created Excel upload directory', ['path' => $uploadPath], 'excel_import');
        }
    }

    public function handleUpload(array $uploadedFile, string $subdirectory = ''): array
    {
        $error = $uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE;

        if ($error !== UPLOAD_ERR_OK) {
            $errorMessage = $this->getUploadErrorMessage($error);
            $this->logger->error('Excel file upload error', [
                'error_code' => $error,
                'error_message' => $errorMessage,
                'file_name' => $uploadedFile['name'] ?? 'unknown'
            ], 'excel_import');
            throw new \RuntimeException($errorMessage);
        }

        // Validate file size
        if ($uploadedFile['size'] > self::MAX_FILE_SIZE) {
            $this->logger->warning('Excel file too large', [
                'file_name' => $uploadedFile['name'],
                'file_size' => $uploadedFile['size'],
                'max_size' => self::MAX_FILE_SIZE
            ], 'excel_import');
            throw new \RuntimeException('File size exceeds maximum allowed size of 50MB');
        }

        if ($uploadedFile['size'] === 0) {
            throw new \RuntimeException('File is empty');
        }

        // Validate file type using multiple methods
        $this->validateFileType($uploadedFile);

        // Generate unique filename
        $extension = strtolower(pathinfo($uploadedFile['name'], PATHINFO_EXTENSION));
        $filename = $this->generateUniqueFilename($uploadedFile['name']);

        // Use subdirectory if provided
        $uploadPath = $subdirectory ? self::UPLOAD_DIR . $subdirectory . '/' : self::UPLOAD_DIR;
        $fullUploadPath = APP_ROOT . $uploadPath;

        // Create subdirectory if it doesn't exist
        if (!is_dir($fullUploadPath)) {
            mkdir($fullUploadPath, 0755, true);
        }

        $destination = $fullUploadPath . $filename;

        // Move uploaded file
        if (!move_uploaded_file($uploadedFile['tmp_name'], $destination)) {
            $this->logger->error('Failed to move Excel file', [
                'file_name' => $uploadedFile['name'],
                'tmp_name' => $uploadedFile['tmp_name'],
                'destination' => $destination
            ], 'excel_import');
            throw new \RuntimeException('Failed to move uploaded file');
        }

        $fileData = [
            'file_name' => $uploadedFile['name'],
            'file_path' => $uploadPath . $filename, // Include subdirectory in path
            'file_type' => $uploadedFile['type'],
            'file_size' => $uploadedFile['size']
        ];

        $this->logger->info('Excel file uploaded successfully', $fileData, 'excel_import');

        return $fileData;
    }



    private function validateFileType(array $uploadedFile): void
    {
        $fileExtension = strtolower(pathinfo($uploadedFile['name'], PATHINFO_EXTENSION));

        // First, check file extension
        if (!in_array($fileExtension, self::ALLOWED_EXTENSIONS)) {
            $this->logger->warning('Invalid file extension for Excel upload', [
                'file_name' => $uploadedFile['name'],
                'extension' => $fileExtension,
                'allowed_extensions' => self::ALLOWED_EXTENSIONS
            ], 'excel_import');
            throw new \RuntimeException(
                "Invalid file extension: .$fileExtension. " .
                "Allowed extensions: " . implode(', ', self::ALLOWED_EXTENSIONS)
            );
        }

        // Then check MIME type
        $detectedMimeType = $this->detectMimeType($uploadedFile['tmp_name']);

        if (!in_array($detectedMimeType, self::ALLOWED_TYPES)) {
            // Special case: .xls files are often detected as application/octet-stream
            if ($fileExtension === 'xls' && $detectedMimeType === 'application/octet-stream') {
                $this->logger->warning('XLS file detected as application/octet-stream, allowing based on extension', [
                    'file_name' => $uploadedFile['name']
                ], 'excel_import');
                return; // Allow this case
            }

            $this->logger->warning('Invalid MIME type for Excel upload', [
                'file_name' => $uploadedFile['name'],
                'detected_mime' => $detectedMimeType,
                'client_mime' => $uploadedFile['type'],
                'allowed_types' => self::ALLOWED_TYPES
            ], 'excel_import');
            throw new \RuntimeException(
                "Invalid file type. Detected type: $detectedMimeType. " .
                "Please upload Excel (.xls, .xlsx) or CSV files only."
            );
        }
    }

    private function detectMimeType(string $filePath): string
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException('File is not readable');
        }

        $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
        if (!$fileInfo) {
            throw new \RuntimeException('Could not open fileinfo database');
        }

        $mimeType = finfo_file($fileInfo, $filePath);
        finfo_close($fileInfo);

        return $mimeType ?: 'unknown';
    }

    private function generateUniqueFilename(string $originalName): string
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $baseName = pathinfo($originalName, PATHINFO_FILENAME);

        // Sanitize filename
        $safeBaseName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $baseName);
        $safeBaseName = substr($safeBaseName, 0, 100); // Limit length

        return $safeBaseName . '_' . uniqid() . '.' . $extension;
    }

    private function getUploadErrorMessage(int $errorCode): string
    {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE => 'File exceeds upload_max_filesize directive in php.ini',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds MAX_FILE_SIZE directive in HTML form',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary folder',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload',
        ];

        return $errorMessages[$errorCode] ?? "Unknown upload error (code: $errorCode)";
    }

    public function deleteFile(string $filePath): bool
    {
        $fullPath = APP_ROOT . $filePath;

        if (file_exists($fullPath) && is_file($fullPath)) {
            $result = unlink($fullPath);

            if ($result) {
                $this->logger->info('Excel file deleted', [
                    'file_path' => $filePath
                ], 'excel_import');
            }

            return $result;
        }

        $this->logger->warning('Excel file not found for deletion', [
            'file_path' => $filePath
        ], 'excel_import');

        return false;
    }

    public function getFile(string $filePath): ?string
    {
        $fullPath = APP_ROOT . $filePath;

        if (file_exists($fullPath) && is_file($fullPath)) {
            return $fullPath;
        }

        $this->logger->warning('Excel file not found', [
            'file_path' => $filePath
        ], 'excel_import');

        return null;
    }

    // Helper method to get allowed extensions (useful for frontend validation)
    public function getAllowedExtensions(): array
    {
        return self::ALLOWED_EXTENSIONS;
    }

    // Helper method to get max file size
    public function getMaxFileSize(): int
    {
        return self::MAX_FILE_SIZE;
    }
}

