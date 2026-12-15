<?php
/**
 * Encryption / Decryption Utilities.
 *
 * Uses AES-256-GCM (authenticated encryption) to encrypt sensitive platform tokens.
 *
 * MIGRATION: Old ciphertexts encoded with AES-256-CBC (v1 format, no auth tag)
 * are transparently decrypted and re-encrypted with GCM on first read where possible.
 * New values are always written in GCM format.
 *
 * Format versions:
 *   v1 (legacy, deprecated): base64( IV[16] | ciphertext )        — CBC, no tag
 *   v2 (current):            base64( "gcm:" | IV[12] | TAG[16] | ciphertext )
 */

require_once __DIR__ . '/../config/config.php';

/** Prefix that distinguishes the GCM v2 format from the legacy CBC v1 format. */
define('ENCRYPT_GCM_PREFIX', 'gcm:');

/**
 * Encrypts a plaintext string using AES-256-GCM.
 *
 * @param string $plaintext
 * @return string|false Base64-encoded "gcm:" prefix + IV(12) + TAG(16) + ciphertext, or false on failure.
 */
function encrypt(string $plaintext) {
    if ($plaintext === '') {
        return $plaintext;
    }

    $cipher = 'aes-256-gcm';
    // Derive a fixed-length 32-byte key from ENCRYPTION_KEY
    $key   = hash('sha256', ENCRYPTION_KEY, true);
    $ivlen = openssl_cipher_iv_length($cipher);
    $iv    = random_bytes($ivlen);       // 12 bytes for GCM
    $tag   = '';

    $ciphertext = openssl_encrypt(
        $plaintext,
        $cipher,
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,          // output param — 16-byte authentication tag
        '',            // additional authenticated data (unused)
        16             // tag length in bytes
    );

    if ($ciphertext === false) {
        return false;
    }

    // Pack: prefix + IV + TAG + ciphertext then base64-encode
    return base64_encode(ENCRYPT_GCM_PREFIX . $iv . $tag . $ciphertext);
}

/**
 * Decrypts a ciphertext produced by encrypt().
 *
 * Automatically handles both:
 *   - v2 (GCM, preferred)
 *   - v1 (legacy CBC, transparent migration path — decrypt succeeds but caller should re-encrypt)
 *
 * @param string $ciphertext
 * @return string|false Decrypted plaintext, or false on failure / authentication failure.
 */
function decrypt(string $ciphertext) {
    if ($ciphertext === '') {
        return $ciphertext;
    }

    $key  = hash('sha256', ENCRYPTION_KEY, true);
    $raw  = base64_decode($ciphertext, true);

    if ($raw === false) {
        return false;
    }

    // ── v2: GCM format ──────────────────────────────────────────────────────
    if (strncmp($raw, ENCRYPT_GCM_PREFIX, strlen(ENCRYPT_GCM_PREFIX)) === 0) {
        $cipher    = 'aes-256-gcm';
        $ivlen     = openssl_cipher_iv_length($cipher);  // 12 bytes
        $taglen    = 16;
        $body      = substr($raw, strlen(ENCRYPT_GCM_PREFIX));

        if (strlen($body) < $ivlen + $taglen) {
            return false;
        }

        $iv         = substr($body, 0, $ivlen);
        $tag        = substr($body, $ivlen, $taglen);
        $ctRaw      = substr($body, $ivlen + $taglen);

        return openssl_decrypt(
            $ctRaw,
            $cipher,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );
    }

    // ── v1 (legacy): CBC format — transparent migration, no auth tag ────────
    // Note: after decrypting, the caller should call encrypt() and persist the
    //       new GCM ciphertext to replace the old one in the database.
    $cipher = 'aes-256-cbc';
    $ivlen  = openssl_cipher_iv_length($cipher);

    if (strlen($raw) <= $ivlen) {
        return false;
    }

    $iv       = substr($raw, 0, $ivlen);
    $ctRaw    = substr($raw, $ivlen);

    return openssl_decrypt($ctRaw, $cipher, $key, OPENSSL_RAW_DATA, $iv);
}

/**
 * Re-encrypts a value if it is still stored in the legacy CBC (v1) format.
 * Call this after a successful decrypt() to migrate old tokens in-place.
 *
 * @param string $storedCiphertext The raw value from the database.
 * @return string|false  The updated GCM ciphertext if migration was needed,
 *                       the original value if already GCM, or false on error.
 */
function maybeReencrypt(string $storedCiphertext) {
    $raw = base64_decode($storedCiphertext, true);
    if ($raw !== false && strncmp($raw, ENCRYPT_GCM_PREFIX, strlen(ENCRYPT_GCM_PREFIX)) === 0) {
        // Already GCM — no migration needed
        return $storedCiphertext;
    }

    // Legacy CBC — decrypt, then re-encrypt with GCM
    $plaintext = decrypt($storedCiphertext);
    if ($plaintext === false || $plaintext === '') {
        return false;
    }

    return encrypt($plaintext);
}
