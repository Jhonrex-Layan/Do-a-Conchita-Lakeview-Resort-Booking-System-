<?php
declare(strict_types=1);

/** Validation and private storage for guest ID pictures. */
class Upload
{
    public static function check(?array $f): array
    {
        $cfg = $GLOBALS['CONFIG']['upload'];
        $fail = fn(string $m) => ['ok' => false, 'error' => $m, 'ext' => '', 'mime' => ''];

        if (!$f || !isset($f['error']) || $f['error'] === UPLOAD_ERR_NO_FILE) {
            return $fail('Upload a clear picture of one valid government-issued ID.');
        }
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
            return $fail('The ID picture is too large. The limit is ' . round($cfg['max_bytes'] / 1048576) . ' MB.');
        }
        if ($f['error'] !== UPLOAD_ERR_OK) return $fail('The ID picture could not be uploaded. Try again.');
        if (!is_uploaded_file($f['tmp_name'])) return $fail('The ID picture upload was not valid.');
        if ($f['size'] > $cfg['max_bytes']) return $fail('The ID picture is too large. The limit is ' . round($cfg['max_bytes'] / 1048576) . ' MB.');
        if ($f['size'] < 10240) return $fail('The ID picture is too small to be readable. Take a clearer photo.');

        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $cfg['extensions'], true)) return $fail('Only JPG, JPEG or PNG pictures are accepted.');

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($f['tmp_name']);
        if (!in_array($mime, $cfg['mimes'], true)) return $fail('The file is not a real JPG or PNG picture.');
        $isPng = $mime === 'image/png';
        if (($isPng && $ext !== 'png') || (!$isPng && $ext === 'png')) return $fail('The file extension does not match the picture type.');

        $info = @getimagesize($f['tmp_name']);
        if (!$info || $info[0] < 300 || $info[1] < 200) return $fail('The ID picture is too small or damaged. Take a clearer, closer photo.');

        return ['ok' => true, 'error' => '', 'ext' => $ext === 'jpeg' ? 'jpg' : $ext, 'mime' => $mime];
    }

    /** Moves the file to private storage under a random name. Returns the stored name. */
    public static function store(array $f, string $ext): string
    {
        $dir = $GLOBALS['CONFIG']['upload']['dir'];
        if (!is_dir($dir) && !mkdir($dir, 0750, true)) throw new RuntimeException('ID storage folder is missing.');
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('Could not save the ID picture.');
        @chmod($dir . '/' . $name, 0640);
        return $name;
    }

    public static function path(string $stored): ?string
    {
        $name = basename($stored); // blocks path traversal
        $p = $GLOBALS['CONFIG']['upload']['dir'] . '/' . $name;
        return is_file($p) ? $p : null;
    }

    public static function delete(string $stored): void
    {
        $p = self::path($stored);
        if ($p) @unlink($p);
    }
}
