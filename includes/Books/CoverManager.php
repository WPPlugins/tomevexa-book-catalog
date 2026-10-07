<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Books;

use WordPress\AiClient\Files\Enums\FileTypeEnum;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;

defined('ABSPATH') || exit;

final class CoverManager
{
    private const SUBDIR = '/tomevexa-book-covers';

    public function importFromUrl(int $postId, string $url): int|\WP_Error
    {
        if ($postId <= 0 || $url === '' || !wp_http_validate_url($url)) {
            return new \WP_Error('invalid_cover', __('URL copertina non valido.', 'tomevexa-book-catalog'));
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $this->ensureDirectory();
        add_filter('upload_dir', [$this, 'filterUploadDir']);
        try {
            $attachmentId = media_sideload_image($url, $postId, get_the_title($postId), 'id');
        } finally {
            remove_filter('upload_dir', [$this, 'filterUploadDir']);
        }

        if (is_wp_error($attachmentId)) return $attachmentId;
        $this->attachToBook($postId, (int) $attachmentId, 'external');
        return (int) $attachmentId;
    }

    public function canGenerateWithAi(): bool
    {
        if (!function_exists('wp_ai_client_prompt')) return false;
        try {
            return (bool) wp_ai_client_prompt()
                ->with_text('Book cover placeholder')
                ->as_output_file_type(FileTypeEnum::inline())
                ->as_output_media_orientation(MediaOrientationEnum::from('portrait'))
                ->is_supported_for_image_generation();
        } catch (\Throwable) {
            return false;
        }
    }

    public function generateWithAi(int $postId): int|\WP_Error
    {
        if ($postId <= 0 || get_post_type($postId) !== 'tomevexa_book') {
            return new \WP_Error('invalid_book', __('Libro non valido.', 'tomevexa-book-catalog'));
        }
        if (!function_exists('wp_ai_client_prompt')) {
            return new \WP_Error('ai_unavailable', __('La generazione IA richiede WordPress 7.0 o successivo.', 'tomevexa-book-catalog'));
        }

        $title = get_the_title($postId);
        $authors = wp_get_post_terms($postId, 'tomevexa_author', ['fields' => 'names']);
        $publisher = wp_get_post_terms($postId, 'tomevexa_publisher', ['fields' => 'names']);
        $description = wp_strip_all_tags((string) get_post_field('post_content', $postId));
        $description = wp_trim_words($description, 55, '…');

        $prompt = sprintf(
            "Create an original portrait-format illustrative book cover placeholder for a catalogue entry. Title: %s. Author(s): %s. Publisher: %s. Description/context: %s. Do not reproduce or imitate an existing commercial cover, publisher logo, trademark, or copyrighted cover artwork. Use original visual concepts, clean editorial composition, and legible title/author text only when the model can render it reliably.",
            $title,
            is_wp_error($authors) ? '' : implode(', ', $authors),
            is_wp_error($publisher) ? '' : implode(', ', $publisher),
            $description
        );

        try {
            $image = wp_ai_client_prompt()
                ->with_text($prompt)
                ->as_output_file_type(FileTypeEnum::inline())
                ->as_output_media_orientation(MediaOrientationEnum::from('portrait'))
                ->generate_image();
        } catch (\Throwable $e) {
            return new \WP_Error('ai_generation_failed', sanitize_text_field($e->getMessage()));
        }
        if (is_wp_error($image)) return $image;
        if (!is_object($image) || !method_exists($image, 'getDataUri')) {
            return new \WP_Error('ai_invalid_image', __('Il provider IA non ha restituito un’immagine utilizzabile.', 'tomevexa-book-catalog'));
        }

        $dataUri = (string) $image->getDataUri();
        if (!preg_match('#^data:(image/(?:png|jpeg|webp));base64,(.+)$#s', $dataUri, $matches)) {
            return new \WP_Error('ai_invalid_image', __('Formato immagine IA non supportato.', 'tomevexa-book-catalog'));
        }
        $binary = base64_decode($matches[2], true);
        if ($binary === false) return new \WP_Error('ai_invalid_image', __('Dati immagine IA non validi.', 'tomevexa-book-catalog'));

        $mime = sanitize_mime_type($matches[1]);
        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };
        $filename = sanitize_file_name(sanitize_title($title) . '-ai-cover.' . $ext);
        return $this->storeBinary($postId, $binary, $filename, $mime, 'ai-generated');
    }

    public function filterUploadDir(array $uploads): array
    {
        $uploads['subdir'] = self::SUBDIR;
        $uploads['path'] = $uploads['basedir'] . self::SUBDIR;
        $uploads['url'] = $uploads['baseurl'] . self::SUBDIR;
        return $uploads;
    }

    private function storeBinary(int $postId, string $binary, string $filename, string $mime, string $source): int|\WP_Error
    {
        $this->ensureDirectory();
        add_filter('upload_dir', [$this, 'filterUploadDir']);
        try {
            $upload = wp_upload_bits($filename, null, $binary);
        } finally {
            remove_filter('upload_dir', [$this, 'filterUploadDir']);
        }
        if (!empty($upload['error'])) return new \WP_Error('cover_upload_failed', sanitize_text_field((string) $upload['error']));

        $attachmentId = wp_insert_attachment([
            'post_mime_type' => $mime,
            'post_title' => sanitize_text_field(get_the_title($postId) . ' — copertina'),
            'post_parent' => $postId,
            'post_status' => 'inherit',
        ], $upload['file'], $postId, true);
        if (is_wp_error($attachmentId)) return $attachmentId;

        require_once ABSPATH . 'wp-admin/includes/image.php';
        $metadata = wp_generate_attachment_metadata((int) $attachmentId, $upload['file']);
        if (is_array($metadata)) wp_update_attachment_metadata((int) $attachmentId, $metadata);
        $this->attachToBook($postId, (int) $attachmentId, $source);
        return (int) $attachmentId;
    }

    private function attachToBook(int $postId, int $attachmentId, string $source): void
    {
        set_post_thumbnail($postId, $attachmentId);
        update_post_meta($postId, '_tomevexa_cover_attachment_id', $attachmentId);
        update_post_meta($postId, '_tomevexa_cover_storage', 'tomevexa-book-covers');
        update_post_meta($postId, '_tomevexa_cover_source_type', sanitize_key($source));
        delete_post_meta($postId, '_tomevexa_cover_import_error');
    }

    private function ensureDirectory(): void
    {
        $uploads = wp_upload_dir();
        if (empty($uploads['basedir'])) return;
        $dir = trailingslashit((string) $uploads['basedir']) . ltrim(self::SUBDIR, '/');
        if (!is_dir($dir)) wp_mkdir_p($dir);
    }
}
