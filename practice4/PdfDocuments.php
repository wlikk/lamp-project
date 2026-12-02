<?php

declare(strict_types=1);

final class PdfDocuments
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    public function __construct(private mysqli $db, private string $sessionKey)
    {
    }

    public function save(array $upload): bool
    {
        $path = $upload['tmp_name'] ?? null;
        $size = $upload['size'] ?? 0;
        $filename = $upload['name'] ?? null;
        if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) ||
            !is_uploaded_file($path) || !is_int($size) || $size < 8 || $size > self::MAX_BYTES ||
            !is_string($filename) || str_contains($filename, '/') || str_contains($filename, chr(92)) ||
            !preg_match('/\A[^\p{C}]{1,250}\.pdf\z/iu', $filename) ||
            (new finfo(FILEINFO_MIME_TYPE))->file($path) !== 'application/pdf') {
            return false;
        }

        $stream = fopen($path, 'rb');
        if ($stream === false) {
            return false;
        }
        try {
            if (fread($stream, 5) !== '%PDF-' || fseek($stream, max(0, $size - 1024)) !== 0 ||
                !preg_match('/%%EOF\s*\z/', stream_get_contents($stream) ?: '')) {
                return false;
            }
            rewind($stream);
            $id = bin2hex(random_bytes(16));
            $data = null;
            $statement = $this->db->prepare(
                'INSERT INTO pdf_documents (id, session_key, filename, contents, byte_size) VALUES (?, ?, ?, ?, ?)'
            );
            $statement->bind_param('sssbi', $id, $this->sessionKey, $filename, $data, $size);
            $sent = 0;
            while ($sent < $size) {
                $chunk = fread($stream, min(65536, $size - $sent));
                if ($chunk === false || $chunk === '' || !$statement->send_long_data(3, $chunk)) {
                    return false;
                }
                $sent += strlen($chunk);
            }
            return $statement->execute();
        } finally {
            fclose($stream);
        }
    }

    public function list(): array
    {
        return $this->db->execute_query(
            'SELECT id, filename, byte_size FROM pdf_documents WHERE session_key = ? ORDER BY created_at DESC, id',
            [$this->sessionKey]
        )->fetch_all(MYSQLI_ASSOC);
    }

    public function find(string $id): ?array
    {
        return $this->db->execute_query(
            'SELECT filename, contents, byte_size FROM pdf_documents WHERE id = ? AND session_key = ?',
            [$id, $this->sessionKey]
        )->fetch_assoc();
    }
}
