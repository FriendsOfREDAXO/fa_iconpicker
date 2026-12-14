<?php

/**
 * package management api (backend only): chunked upload and step-wise import with progress
 *
 * requests: index.php?rex-api-call=fa_iconpicker_packages&method=<METHOD>&_csrf_token=...
 *  - upload        chunked upload (dropzone chunking), bypasses upload_max_filesize/post_max_size
 *  - download      load latest Font Awesome Free 7.x from GitHub into the upload folder
 *  - import-start  analyse and prepare uploaded zip
 *  - import-step   import next batch of icons
 *  - import-finish process css, activate, cleanup
 *
 * @author Peter Schulze | p.schulze@bitshifters.de
 */
class rex_api_fa_iconpicker_packages extends rex_api_function
{
    /**
     * max upload size in bytes
     */
    public const MAX_UPLOAD_SIZE = 300 * 1024 * 1024;

    protected $published = false;

    protected function requiresCsrfProtection() {
        return true;
    }

    /**
     * chunk size for uploads (fits into upload_max_filesize and post_max_size of server)
     *
     * @return int bytes
     */
    public static function getChunkSize(): int {
        $limits = [8 * 1024 * 1024];

        foreach(['upload_max_filesize', 'post_max_size'] as $ini) {
            $bytes = rex_fa_importer::iniBytes((string)ini_get($ini));

            if($bytes > 0) {
                // leave room for multipart overhead and other fields
                $limits[] = (int)floor($bytes * 0.9) - 64 * 1024;
            }
        }

        return max(256 * 1024, min($limits));
    }

    function execute() {
        $user = rex::getUser();

        if(!$user || !($user->isAdmin() || $user->hasPerm('fa_iconpicker[settings]'))) {
            $this->sendJson(['error' => rex_i18n::msg('fa_iconpicker_error_permission')], rex_response::HTTP_FORBIDDEN);
        }

        try {
            switch(rex_request('method', 'string')) {
                case 'upload':
                    $this->sendJson($this->handleUpload());

                case 'download':
                    $this->sendJson(['status' => 'uploaded', 'file' => rex_fa_downloader::download()]);

                case 'import-start':
                    $this->sendJson($this->publicState(rex_fa_importer::start(rex_request('file', 'string'))));

                case 'import-step':
                    $this->sendJson($this->publicState(rex_fa_importer::step(rex_request('job', 'string'))));

                case 'import-finish':
                    $this->sendJson($this->publicState(rex_fa_importer::finish(rex_request('job', 'string'))));

                default:
                    $this->sendJson(['error' => 'unknown method'], rex_response::HTTP_BAD_REQUEST);
            }
        } catch (Throwable $e) {
            $this->sendJson(['error' => $e->getMessage()], rex_response::HTTP_INTERNAL_ERROR);
        }
    }

    /**
     * handle (chunked) upload
     *
     * @return array
     * @throws Exception
     */
    private function handleUpload(): array {
        $uploadFolder = rex_fa_importer::getUploadFolder();

        if(!is_dir($uploadFolder)) {
            throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_upload_not_existing"), $uploadFolder));
        }

        if(!is_writable($uploadFolder)) {
            throw new Exception(rex_i18n::rawMsg("fa_iconpicker_error_upload_not_writable"));
        }

        if(!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            throw new Exception(sprintf(rex_i18n::rawMsg('fa_iconpicker_error_file_upload_limit'), ini_get('post_max_size')));
        }

        $upload = $_FILES['file'];

        if((int)$upload['error'] !== UPLOAD_ERR_OK) {
            if(in_array((int)$upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw new Exception(sprintf(rex_i18n::rawMsg('fa_iconpicker_error_file_upload_limit'), ini_get('upload_max_filesize')));
            }

            throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_file_upload_failed"), rex_escape((string)$upload['name'])));
        }

        $name = preg_replace('@[^a-z0-9\.\-_]+@i', '-', rex_path::basename((string)$upload['name']));

        if(!preg_match('@\.zip$@i', $name)) {
            throw new Exception(rex_i18n::rawMsg('fa_iconpicker_dropzone_dictInvalidFileType'));
        }

        $totalSize = rex_request('dztotalfilesize', 'int', (int)$upload['size']);

        if($totalSize > self::MAX_UPLOAD_SIZE) {
            throw new Exception(sprintf(rex_i18n::rawMsg('fa_iconpicker_error_file_too_big'), round(self::MAX_UPLOAD_SIZE / 1024 / 1024)));
        }

        $uuid = preg_replace('@[^a-z0-9\-]@i', '', rex_request('dzuuid', 'string', ''));

        // not chunked
        if($uuid === '') {
            rex_file::delete($uploadFolder.$name);

            if(!move_uploaded_file($upload['tmp_name'], $uploadFolder.$name)) {
                throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_file_upload_failed"), rex_escape($name)));
            }

            return ['status' => 'uploaded', 'file' => $name];
        }

        // chunked: append chunk to part file
        $partsFolder = $uploadFolder.'.parts'.DIRECTORY_SEPARATOR;
        rex_dir::create($partsFolder);

        $partFile = $partsFolder.$uuid.'.part';
        $chunkIndex = rex_request('dzchunkindex', 'int', 0);
        $chunkCount = rex_request('dztotalchunkcount', 'int', 1);
        $offset = rex_request('dzchunkbyteoffset', 'int', 0);

        if($chunkIndex == 0) {
            rex_file::delete($partFile);
        }

        clearstatcache(true, $partFile);
        $currentSize = (is_file($partFile) ? filesize($partFile) : 0);

        if($currentSize != $offset) {
            throw new Exception(rex_i18n::rawMsg('fa_iconpicker_error_upload_chunk'));
        }

        $in = fopen($upload['tmp_name'], 'rb');
        $out = fopen($partFile, 'ab');

        if(!$in || !$out) {
            throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_file_upload_failed"), rex_escape($name)));
        }

        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        if($chunkIndex < $chunkCount - 1) {
            return ['status' => 'chunk', 'chunk' => $chunkIndex];
        }

        clearstatcache(true, $partFile);

        if(filesize($partFile) != $totalSize) {
            rex_file::delete($partFile);
            throw new Exception(rex_i18n::rawMsg('fa_iconpicker_error_upload_chunk'));
        }

        rex_file::delete($uploadFolder.$name);

        if(!rename($partFile, $uploadFolder.$name)) {
            throw new Exception(sprintf(rex_i18n::rawMsg("fa_iconpicker_error_file_upload_failed"), rex_escape($name)));
        }

        return ['status' => 'uploaded', 'file' => $name];
    }

    /**
     * reduce state to public data
     *
     * @param array $state
     * @return array
     */
    private function publicState(array $state): array {
        return [
            'id' => $state['id'],
            'status' => $state['status'],
            'variant' => $state['variant'],
            'version' => $state['version'],
            'subset' => $state['subset'],
            'styles' => $state['styles'],
            'total' => $state['total'],
            'done' => $state['done'],
            'log' => $state['log'],
            'activated' => $state['activated'] ?? false,
        ];
    }

    /**
     * @param array $data
     * @param string $status
     * @return never
     */
    private function sendJson(array $data, string $status = rex_response::HTTP_OK) {
        rex_response::cleanOutputBuffers();
        rex_response::setStatus($status);
        rex_response::sendJson($data);
        exit();
    }
}
