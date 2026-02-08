/**
 * 9W AI Writing Assistant — Spell Checker Dashboard Widget + Settings
 */
(function ($) {
    'use strict';

    if (typeof nwaiSpell === 'undefined') {
        return;
    }

    /**
     * Ignore a single error.
     */
    $(document).on('click', '.nwai-spell-ignore', function () {
        var $btn   = $(this);
        var $item  = $btn.closest('.nwai-spell-item');
        var id     = $btn.data('id');

        $btn.prop('disabled', true);

        $.post(ajaxurl, {
            action:   '9w_ai_spell_ignore',
            nonce:    nwaiSpell.nonce,
            error_id: id
        }, function (res) {
            if (res.success) {
                $item.fadeOut(300, function () {
                    $item.remove();
                    updateCounts();
                });
            } else {
                alert(nwaiSpell.i18n.error);
                $btn.prop('disabled', false);
            }
        }).fail(function () {
            alert(nwaiSpell.i18n.error);
            $btn.prop('disabled', false);
        });
    });

    /**
     * Ignore everywhere (add to dictionary).
     */
    $(document).on('click', '.nwai-spell-ignore-all', function () {
        var $btn   = $(this);
        var id     = $btn.data('id');
        var word   = $btn.data('word');

        $btn.prop('disabled', true);

        $.post(ajaxurl, {
            action:   '9w_ai_spell_ignore_all',
            nonce:    nwaiSpell.nonce,
            error_id: id,
            word:     word
        }, function (res) {
            if (res.success) {
                // Remove all instances of this word.
                $('.nwai-spell-ignore-all[data-word="' + word + '"]')
                    .closest('.nwai-spell-item')
                    .fadeOut(300, function () {
                        $(this).remove();
                        updateCounts();
                    });
            } else {
                alert(nwaiSpell.i18n.error);
                $btn.prop('disabled', false);
            }
        }).fail(function () {
            alert(nwaiSpell.i18n.error);
            $btn.prop('disabled', false);
        });
    });

    /**
     * Run scan now — confirm with page count, then start.
     */
    $(document).on('click', '.nwai-spell-run-scan', function () {
        var $btn = $(this);

        if ($btn.prop('disabled')) {
            return;
        }

        var msg = nwaiSpell.i18n.confirm_scan;
        if (nwaiSpell.totalPages > 0) {
            msg += '\n\n' + nwaiSpell.i18n.confirm_scan_pages
                .replace('%d', nwaiSpell.totalPages);
        }

        if (!confirm(msg)) {
            return;
        }

        $btn.prop('disabled', true).text(nwaiSpell.i18n.scanning);

        $.post(ajaxurl, {
            action: '9w_ai_spell_run_scan',
            nonce:  nwaiSpell.nonce
        }, function (res) {
            if (res.success) {
                showProgressBar();
                pollScanStatus();
            } else {
                alert(res.data && res.data.message ? res.data.message : nwaiSpell.i18n.error);
                $btn.prop('disabled', false).text(nwaiSpell.i18n.run_scan);
            }
        }).fail(function () {
            alert(nwaiSpell.i18n.error);
            $btn.prop('disabled', false).text(nwaiSpell.i18n.run_scan);
        });
    });

    /**
     * Cancel a running scan.
     */
    $(document).on('click', '.nwai-spell-cancel-scan', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);

        $.post(ajaxurl, {
            action: '9w_ai_spell_cancel_scan',
            nonce:  nwaiSpell.nonce
        }, function (res) {
            if (res.success) {
                location.reload();
            } else {
                $btn.prop('disabled', false);
            }
        }).fail(function () {
            $btn.prop('disabled', false);
        });
    });

    /**
     * Show progress bar in the header.
     */
    function showProgressBar() {
        var $header = $('.nwai-spell-header');

        // Replace run button with cancel button.
        $header.find('.nwai-spell-run-scan').replaceWith(
            '<button type="button" class="button nwai-spell-cancel-scan">' +
                nwaiSpell.i18n.cancel_scan +
            '</button>'
        );

        // Insert progress wrap if not already present.
        if (!$header.find('.nwai-spell-progress-wrap').length) {
            $header.prepend(
                '<div class="nwai-spell-progress-wrap">' +
                    '<span class="nwai-spell-status nwai-spell-scanning">' + nwaiSpell.i18n.scan_started + '</span>' +
                    '<div class="nwai-spell-progress-bar"><div class="nwai-spell-progress-fill" style="width:0%"></div></div>' +
                    '<span class="nwai-spell-hint">' + nwaiSpell.i18n.scan_hint + '</span>' +
                '</div>'
            );
        }
    }

    /**
     * Poll scan status every 5 seconds with live progress updates.
     */
    function pollScanStatus() {
        var interval = setInterval(function () {
            $.post(ajaxurl, {
                action: '9w_ai_spell_scan_status',
                nonce:  nwaiSpell.nonce
            }, function (res) {
                if (!res.success) return;

                var data = res.data;

                if (data.in_progress && data.paused) {
                    // Paused — show message, stop polling.
                    clearInterval(interval);
                    $('.nwai-spell-scanning').removeClass('nwai-spell-scanning')
                        .addClass('nwai-spell-paused')
                        .text(nwaiSpell.i18n.scan_paused);
                    $('.nwai-spell-hint').remove();
                } else if (data.in_progress) {
                    var pct = data.total_urls > 0
                        ? Math.round(data.current_offset / data.total_urls * 100)
                        : 0;
                    var text = nwaiSpell.i18n.scanning_page
                        .replace('%1$d', data.current_offset)
                        .replace('%2$d', data.total_urls)
                        .replace('%3$d', pct);

                    $('.nwai-spell-scanning').text(text);
                    $('.nwai-spell-progress-fill').css('width', pct + '%');
                } else {
                    clearInterval(interval);
                    location.reload();
                }
            });
        }, 5000);
    }

    /**
     * Update error counts after removing items.
     */
    function updateCounts() {
        // Update per-page counts.
        $('.nwai-spell-page').each(function () {
            var $page  = $(this);
            var count  = $page.find('.nwai-spell-item').length;
            $page.find('.nwai-spell-count').text('(' + count + ')');

            if (count === 0) {
                $page.fadeOut(300, function () { $(this).remove(); });
            }
        });

        // Update total summary.
        var total = $('.nwai-spell-item').length;
        var pages = $('.nwai-spell-page:visible').length;

        if (total === 0) {
            $('.nwai-spell-summary').html('<strong>' + nwaiSpell.i18n.no_errors + '</strong>');
            $('.nwai-spell-errors').remove();
        } else {
            var summary = nwaiSpell.i18n.errors_found
                .replace('%1$d', total)
                .replace('%2$d', pages);
            $('.nwai-spell-summary strong').text(summary);
        }
    }

    /**
     * Build a "Clear all" button element.
     */
    function buildClearBtn() {
        return '<button type="button" id="nwai-dict-clear" class="nwai-dict-clear-btn">' +
            nwaiSpell.i18n.clear_all +
            '</button>';
    }

    /**
     * Ensure the dictionary list container exists and has a "Clear all" button at the end.
     */
    function ensureDictList() {
        var $list = $('.nwai-dictionary-list');
        if (!$list.length) {
            $list = $('<div class="nwai-dictionary-list" style="margin-bottom: 12px;"></div>');
            var $noWords = $('#nwai-dict-no-words');
            if ($noWords.length) {
                $noWords.replaceWith($list);
            } else {
                $('.nwai-dict-io-row').before($list);
            }
        }
        if (!$list.find('#nwai-dict-clear').length) {
            $list.append(buildClearBtn());
        }
        return $list;
    }

    /**
     * Settings page: add word to dictionary.
     */
    $(document).on('click', '#nwai-dict-add-btn', function () {
        var $input = $('#nwai-dict-add-word');
        var word   = $.trim($input.val());

        if (!word) {
            $input.focus();
            return;
        }

        var $list = ensureDictList();

        var escaped = $('<span>').text(word).html();
        var chip = '<span class="nwai-dictionary-word">' +
            escaped +
            '<input type="hidden" name="9w_ai_custom_dictionary[' + escaped + ']" value="all">' +
            '<button type="button" class="nwai-dict-remove" title="' + nwaiSpell.i18n.remove + '">&times;</button>' +
            '</span>';

        // Insert before the "Clear all" button.
        $list.find('#nwai-dict-clear').before(chip);
        $input.val('').focus();
    });

    /**
     * Settings page: remove word from dictionary.
     */
    $(document).on('click', '.nwai-dict-remove', function () {
        $(this).closest('.nwai-dictionary-word').remove();
    });

    /**
     * Allow pressing Enter in the add-word input to add it.
     */
    $(document).on('keydown', '#nwai-dict-add-word', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $('#nwai-dict-add-btn').trigger('click');
        }
    });

    /**
     * Settings page: export dictionary as .txt file.
     */
    $(document).on('click', '#nwai-dict-export', function () {
        var words = [];
        $('.nwai-dictionary-word input[type="hidden"]').each(function () {
            var name = $(this).attr('name') || '';
            var match = name.match(/^9w_ai_custom_dictionary\[(.+)\]$/);
            if (match) {
                words.push(match[1]);
            }
        });

        if (!words.length) {
            return;
        }

        var blob = new Blob([words.join('\n')], { type: 'text/plain' });
        var url  = URL.createObjectURL(blob);
        var a    = document.createElement('a');
        a.href     = url;
        a.download = 'custom-dictionary.txt';
        a.click();
        URL.revokeObjectURL(url);
    });

    /**
     * Settings page: import dictionary from .txt file.
     */
    $(document).on('click', '#nwai-dict-import-btn', function () {
        $('#nwai-dict-import-file').trigger('click');
    });

    $(document).on('change', '#nwai-dict-import-file', function () {
        var file = this.files[0];
        if (!file) {
            return;
        }

        var reader = new FileReader();
        reader.onload = function (e) {
            var lines = e.target.result.split(/\r?\n/).map(function (l) { return l.trim(); }).filter(Boolean);
            if (!lines.length) {
                return;
            }

            var $list = ensureDictList();

            // Get current words to skip duplicates.
            var current = [];
            $list.find('.nwai-dictionary-word input[type="hidden"]').each(function () {
                var name = $(this).attr('name') || '';
                var match = name.match(/^9w_ai_custom_dictionary\[(.+)\]$/);
                if (match) {
                    current.push(match[1].toLowerCase());
                }
            });

            var $clearBtn = $list.find('#nwai-dict-clear');
            lines.forEach(function (word) {
                if (current.indexOf(word.toLowerCase()) !== -1) {
                    return;
                }
                var escaped = $('<span>').text(word).html();
                var chip = '<span class="nwai-dictionary-word">' +
                    escaped +
                    '<input type="hidden" name="9w_ai_custom_dictionary[' + escaped + ']" value="all">' +
                    '<button type="button" class="nwai-dict-remove" title="' + nwaiSpell.i18n.remove + '">&times;</button>' +
                    '</span>';
                $clearBtn.before(chip);
                current.push(word.toLowerCase());
            });
        };
        reader.readAsText(file);

        // Reset so the same file can be re-imported.
        $(this).val('');
    });

    /**
     * Settings page: clear all dictionary words.
     */
    $(document).on('click', '#nwai-dict-clear', function () {
        if (!confirm(nwaiSpell.i18n.confirm_clear)) {
            return;
        }
        var $list = $('.nwai-dictionary-list');
        $list.replaceWith('<p class="description" id="nwai-dict-no-words">' + nwaiSpell.i18n.no_words_yet + '</p>');
    });

    // If a scan is already in progress when page loads, start polling.
    if ($('.nwai-spell-scanning').length) {
        pollScanStatus();
    }

})(jQuery);
