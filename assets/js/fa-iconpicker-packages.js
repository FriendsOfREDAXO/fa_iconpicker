/**
 * FA picker: package management (chunked upload + step-wise import with progress)
 */
(function ($) {
    'use strict';

    if (typeof Dropzone === 'undefined') {
        return;
    }

    const i18n = (key, fallback) => (typeof FAPickerAddonI18N !== 'undefined' && FAPickerAddonI18N[key]) ? FAPickerAddonI18N[key] : (fallback || key);

    const escapeHtml = (value) => String(value === null || value === undefined ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');

    const format = (text, ...values) => {
        let i = 0;
        return text.replace(/%[sd]/g, () => (values[i++] !== undefined ? values[i - 1] : ''));
    };

    /**
     * import queue (imports run one after another)
     */
    class FAPackageImporter {
        constructor(panel) {
            this.panel = panel;
            this.api = JSON.parse(panel.attr('data-api'));
            this.queue = Promise.resolve();
            this.running = 0;
            this.status = panel.find('.fa-picker-import-status');
            this.jobs = panel.find('.fa-picker-import-jobs');
        }

        url(method) {
            const params = new URLSearchParams(this.api);
            params.set('method', method);
            return 'index.php?' + params.toString();
        }

        request(method, data) {
            return new Promise((resolve, reject) => {
                $.ajax({
                    url: this.url(method),
                    type: 'POST',
                    dataType: 'json',
                    data: data,
                    timeout: 0
                }).done(resolve).fail((xhr) => {
                    let message = xhr.statusText || 'error';

                    if (xhr.responseJSON && xhr.responseJSON.error) {
                        message = xhr.responseJSON.error;
                    } else if (xhr.responseText) {
                        message = $('<div>').html(xhr.responseText).text().trim().substring(0, 500) || message;
                    }

                    reject(new Error(message));
                });
            });
        }

        enqueue(file) {
            this.running++;
            this.status.removeClass('hidden');
            this.panel.find('.fa-picker-import-done').addClass('hidden');

            const job = $(
                '<div class="fa-picker-import-job">' +
                    '<div class="fa-picker-import-job-title"><i class="rex-icon fa-clock-o"></i> <strong>' + escapeHtml(file) + '</strong></div>' +
                    '<div class="progress"><div class="progress-bar progress-bar-striped active" role="progressbar" style="width: 0%">0%</div></div>' +
                    '<div class="fa-picker-import-job-step">' + escapeHtml(i18n('fa_iconpicker_import_waiting')) + '</div>' +
                    '<ul class="fa-picker-import-job-log"></ul>' +
                '</div>'
            ).appendTo(this.jobs);

            this.queue = this.queue
                .then(() => this.run(file, job))
                .catch(() => {})
                .then(() => {
                    this.running--;

                    if (this.running === 0) {
                        this.panel.find('.fa-picker-import-done').removeClass('hidden');
                    }
                });
        }

        setProgress(job, percent, text) {
            percent = Math.max(0, Math.min(100, Math.round(percent)));
            job.find('.progress-bar').css('width', percent + '%').text(percent + '%');

            if (text) {
                job.find('.fa-picker-import-job-step').text(text);
            }
        }

        log(job, lines) {
            const log = job.find('.fa-picker-import-job-log');
            log.empty();
            (lines || []).forEach((line) => $('<li>').text(line).appendTo(log));
        }

        async run(file, job) {
            const icon = job.find('.fa-picker-import-job-title i');
            icon.attr('class', 'rex-icon fa-cog fa-spin');

            try {
                this.setProgress(job, 2, i18n('fa_iconpicker_import_step_analyse'));
                let state = await this.request('import-start', {file: file});
                this.log(job, state.log);

                while (state.status === 'importing') {
                    const percent = 5 + (state.total > 0 ? state.done / state.total : 1) * 85;
                    this.setProgress(job, percent, format(i18n('fa_iconpicker_import_step_icons'), state.done.toLocaleString(), state.total.toLocaleString()));
                    state = await this.request('import-step', {job: state.id});
                }

                this.setProgress(job, 92, i18n('fa_iconpicker_import_step_finish'));
                state = await this.request('import-finish', {job: state.id});
                this.log(job, state.log);

                this.setProgress(job, 100, i18n('fa_iconpicker_import_step_done'));
                job.addClass('success').find('.progress-bar').removeClass('active progress-bar-striped').addClass('progress-bar-success');
                icon.attr('class', 'rex-icon fa-check');
            } catch (error) {
                job.addClass('error').find('.progress-bar').removeClass('active progress-bar-striped').addClass('progress-bar-danger');
                job.find('.fa-picker-import-job-step').text(i18n('fa_iconpicker_import_step_error') + ' ' + error.message);
                icon.attr('class', 'rex-icon fa-exclamation-triangle');
                throw error;
            }
        }
    }

    $(document).on('rex:ready', function () {
        const panel = $('#rex-page-fa-iconpicker-packages #fa-picker-upload-panel');

        // tooltips and delete confirmation in package lists
        $('#rex-page-fa-iconpicker-packages .rex-page-main [data-toggle="tooltip"]').tooltip({html: true});
        $("#rex-page-fa-iconpicker-packages .rex-fa-packages-wrapper button[name='delete']").on('click', function () {
            return confirm(i18n('fa_iconpicker_action_delete_confirm'));
        });

        if (panel.length === 0 || panel.find('#fa-picker-upload')[0].dropzone) {
            return;
        }

        const importer = new FAPackageImporter(panel);

        // load latest Font Awesome Free from GitHub, then import like an upload
        panel.find('#rex-fa-download-latest').on('click', function () {
            const button = $(this);
            const label = button.html();

            button.prop('disabled', true).html('<i class="rex-icon fa-spinner fa-spin"></i> ' + escapeHtml(i18n('fa_iconpicker_download_running')));

            importer.request('download', {}).then((response) => {
                button.remove();
                importer.enqueue(response.file);
            }).catch((error) => {
                button.prop('disabled', false).html(label);
                $('<p class="text-danger">').text(i18n('fa_iconpicker_import_step_error') + ' ' + error.message).insertAfter(button);
            });
        });
        const api = JSON.parse(panel.attr('data-api'));
        const uploadParams = new URLSearchParams(api);
        uploadParams.set('method', 'upload');

        const dropzone = new Dropzone('#fa-picker-upload', {
            url: 'index.php?' + uploadParams.toString(),
            paramName: 'file',
            timeout: 0,
            maxFiles: 5,
            maxFilesize: parseInt(panel.attr('data-max-filesize'), 10) || 300,
            acceptedFiles: '.zip',
            clickable: true,
            createImageThumbnails: false,
            autoProcessQueue: false,
            addRemoveLinks: true,
            parallelUploads: 1,

            // chunked upload bypasses upload_max_filesize / post_max_size of the server
            chunking: true,
            forceChunking: true,
            chunkSize: parseInt(panel.attr('data-chunk-size'), 10) || 2000000,
            parallelChunkUploads: false,
            retryChunks: true,
            retryChunksLimit: 3,

            // translations
            dictDefaultMessage: i18n('fa_iconpicker_dropzone_dictDefaultMessage'),
            dictFallbackMessage: i18n('fa_iconpicker_dropzone_dictFallbackMessage'),
            dictFileTooBig: i18n('fa_iconpicker_dropzone_dictFileTooBig'),
            dictInvalidFileType: i18n('fa_iconpicker_dropzone_dictInvalidFileType'),
            dictResponseError: i18n('fa_iconpicker_dropzone_dictResponseError'),
            dictCancelUpload: i18n('fa_iconpicker_dropzone_dictCancelUpload'),
            dictUploadCanceled: i18n('fa_iconpicker_dropzone_dictUploadCanceled'),
            dictCancelUploadConfirmation: i18n('fa_iconpicker_dropzone_dictCancelUploadConfirmation'),
            dictRemoveFile: i18n('fa_iconpicker_dropzone_dictRemoveFile'),
            dictRemoveFileConfirmation: null,
            dictMaxFilesExceeded: i18n('fa_iconpicker_dropzone_dictMaxFilesExceeded'),
            dictFileSizeUnits: {tb: "TB", gb: "GB", mb: "MB", kb: "KB", b: "b"},

            init: function () {
                const dz = this;

                panel.find('.dropzone-actions').removeClass('hidden');
                panel.find('#rex-fa-start-upload').on('click', () => dz.processQueue());
                panel.find('#rex-fa-clear-queue').on('click', () => dz.removeAllFiles(true));

                // upload progress with transferred size
                dz.on('uploadprogress', function (file, progress, bytesSent) {
                    const element = file.previewElement.querySelector('.dz-filename span');

                    if (element) {
                        const total = file.size / 1024 / 1024;
                        const sent = Math.min(total, (file.upload && file.upload.bytesSent ? file.upload.bytesSent : bytesSent) / 1024 / 1024);
                        element.textContent = file.name + ' – ' + format(i18n('fa_iconpicker_upload_progress'), sent.toFixed(1), total.toFixed(1), Math.round(progress));
                    }
                });

                // continue with next file
                dz.on('complete', function () {
                    if (dz.getQueuedFiles().length > 0) {
                        dz.processQueue();
                    }
                });
            },

            success: function (file, response) {
                // chunked: dropzone passes an empty response here, the final file name was read in chunksUploaded
                if (typeof response === 'string') {
                    try {
                        response = JSON.parse(response);
                    } catch (e) {
                        response = {};
                    }
                }

                if (!(file.upload && file.upload.chunked) && (!response || response.status !== 'uploaded')) {
                    this.emit('error', file, (response && response.error) || i18n('fa_iconpicker_dropzone_dictResponseError'));
                    return;
                }

                file.previewElement.classList.add('dz-success');
                const element = file.previewElement.querySelector('.dz-filename span');

                if (element) {
                    element.textContent = file.name + ' – ' + i18n('fa_iconpicker_upload_done');
                }

                // fallback: same sanitizing as server side
                importer.enqueue(file.faUploadedName || (response && response.file) || file.name.replace(/[^a-z0-9.\-_]+/gi, '-'));
            },

            chunksUploaded: function (file, done) {
                // dropzone keeps the xhr of the last chunk (holds the final file name)
                let last = null;

                try {
                    last = file.xhr ? JSON.parse(file.xhr.responseText) : null;
                } catch (e) {}

                if (last && last.error) {
                    this.emit('error', file, last.error);
                    this.emit('complete', file);
                    return;
                }

                if (last && last.file) {
                    file.faUploadedName = last.file;
                }

                done();
            },

            error: function (file, response) {
                let message = response;

                if (response && typeof response === 'object') {
                    message = response.error || response.message || JSON.stringify(response);
                }

                file.previewElement.classList.add('dz-error');
                file.previewElement.querySelectorAll('[data-dz-errormessage]').forEach((node) => {
                    node.textContent = message;
                });
            }
        });
    });
})(jQuery);
