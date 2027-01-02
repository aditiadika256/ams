<?php

use App\Domain\System\DatabaseBackupCipher;

it('encrypts and authenticates a database archive while streaming it', function (): void {
    $source = tempnam(sys_get_temp_dir(), 'ams-backup-source-');
    $encrypted = tempnam(sys_get_temp_dir(), 'ams-backup-encrypted-');
    $decrypted = tempnam(sys_get_temp_dir(), 'ams-backup-decrypted-');
    $contents = str_repeat('database archive row', 128);

    try {
        file_put_contents($source, $contents);
        $cipher = new DatabaseBackupCipher;
        $key = random_bytes(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);

        $cipher->encryptFile($source, $encrypted, $key);
        expect(file_get_contents($encrypted))->not->toBe($contents);

        $cipher->decryptFile($encrypted, $decrypted, $key);
        expect(file_get_contents($decrypted))->toBe($contents);

        $tampered = file_get_contents($encrypted);
        $tampered[strlen($tampered) - 1] = chr(ord($tampered[strlen($tampered) - 1]) ^ 1);
        file_put_contents($encrypted, $tampered);

        expect(fn () => $cipher->decryptFile($encrypted, $decrypted, $key))
            ->toThrow(RuntimeException::class);
    } finally {
        unlink($source);
        unlink($encrypted);
        unlink($decrypted);
    }
});
