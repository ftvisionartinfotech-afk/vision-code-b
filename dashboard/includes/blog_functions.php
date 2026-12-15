<?php
/**
 * Blog Common Utility Functions.
 */

/**
 * Generate a unique slug for a blog category.
 */
function generate_category_slug($pdo, $name, $currentId = null) {
    if ($currentId !== null) {
        $stmt = $pdo->prepare("SELECT name, slug FROM product_category WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $currentId]);
        $row = $stmt->fetch();
        if ($row && $row['name'] === $name) {
            return $row['slug'];
        }
    }
    
    $slug = preg_replace("/-$/", "", preg_replace('/[^a-z0-9]+/i', "-", strtolower($name)));
    if (empty($slug)) {
        $slug = 'category';
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM product_category WHERE slug LIKE :slug_pattern");
    $stmt->execute(['slug_pattern' => $slug . '%']);
    $numHits = (int) $stmt->fetchColumn();
    
    if ($numHits <= 0) {
        return $slug;
    } else {
        return $slug . '-' . $numHits;
    }
}

/**
 * Generate a unique slug for a blog post.
 */
function generate_blog_slug($pdo, $title, $currentId = null) {
    if ($currentId !== null) {
        $stmt = $pdo->prepare("SELECT title, slug FROM tbl_blog WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $currentId]);
        $row = $stmt->fetch();
        if ($row && $row['title'] === $title) {
            return $row['slug'];
        }
    }
    
    $slug = preg_replace("/-$/", "", preg_replace('/[^a-z0-9]+/i', "-", strtolower($title)));
    if (empty($slug)) {
        $slug = 'blog';
    }
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tbl_blog WHERE slug LIKE :slug_pattern");
    $stmt->execute(['slug_pattern' => $slug . '%']);
    $numHits = (int) $stmt->fetchColumn();
    
    if ($numHits <= 0) {
        return $slug;
    } else {
        return $slug . '-' . $numHits;
    }
}

/**
 * Handle blog image upload.
 */
function blog_image_upload($elemName, $relativeUploadDir = '../../upload/blog/') {
    if (empty($_FILES[$elemName]['name']) || $_FILES[$elemName]['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    
    $allowedExtensions = ['.jpg', '.gif', '.bmp', '.png', '.jpeg', '.webp'];
    $filename = $_FILES[$elemName]['name'];
    
    // Get extension
    $dotPos = strrpos($filename, '.');
    if ($dotPos === false) {
        return false;
    }
    $ext = strtolower(substr($filename, $dotPos));
    
    if (!in_array($ext, $allowedExtensions)) {
        return false;
    }
    
    // Ensure upload dir exists
    if (!is_dir($relativeUploadDir)) {
        mkdir($relativeUploadDir, 0755, true);
    }
    
    // Always generate a cryptographically secure, user-input-detached filename.
    // Never reuse the original user-supplied filename to prevent path traversal / extension tricks.
    $safeBaseName = preg_replace('/[^a-z0-9_-]/', '', strtolower(pathinfo($filename, PATHINFO_FILENAME)));
    $safeBaseName = substr($safeBaseName ?: 'image', 0, 40);
    $fileNewName  = bin2hex(random_bytes(8)) . '_' . $safeBaseName . $ext;

    $targetPath = rtrim($relativeUploadDir, '/') . '/' . $fileNewName;
    if (move_uploaded_file($_FILES[$elemName]['tmp_name'], $targetPath)) {
        return $fileNewName;
    }

    return false;
}
