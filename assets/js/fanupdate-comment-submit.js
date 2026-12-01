/**
 * FanUpdate — fanupdate-comment-submit.js
 *
 * Front-end comment submission via AJAX.
 * Requires: fanupdate.js (makeRequest, $, getEventTarget, addEvent)
 *
 * Copyright (c) Jenny Ferenc
 * Copyright (c) 2020 Ekaterina (contributor) http://scripts.robotess.net
 * Copyright (c) 2026 modernised for current browsers
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * any later version.
 */

'use strict';

function submitCmt(e) {
    e.preventDefault();

    const f        = e.currentTarget;  // the <form>
    const targetID = 'newComment';

    // The whole form, so the spam-guard fields added by PHP are included.
    const data = new URLSearchParams(new FormData(f));

    if (!data.get('comment')) {
        alert('Your comment is blank!');
        return false;
    }

    // Custom templates may give the checkbox any value, or none.
    if (data.has('remember_me')) {
        data.set('remember_me', 'y');
    }
    data.set('submit_comment', 'ajax');

    makeRequest(f.action, targetID, 'POST', data.toString(), submitCmtCallback);

    location.hash = targetID;

    return false;
}

function submitCmtCallback(responseText, targetID, url) {
    const el = $(targetID);
    el.innerHTML = responseText;

    const success = /^<!-- SUCCESS/;

    if (responseText.match(success)) {
        const toRemove = $('comments-form');
        if (toRemove) {
            toRemove.parentNode.removeChild(toRemove);
        }
    } else {
        // failed — regenerate captcha if enabled
        const captchaImg = $('captcha-img');
        if (captchaImg) {
            const path = url.replace('process.php', '');
            captchaImg.src = path + 'captcha.php?' + Math.random();
        }
    }
}

// ── Form initialisation ─────────────────────────────────────────────────────

function submitCmtInit() {
    const form = $('comments-form');
    if (!form) { return; }

    if (!form.dataset.submitWired) {
        form.addEventListener('submit', submitCmt);
        form.dataset.submitWired = '1';
    }
}

// Loaded mid-page by FanUpdate::printBlog(), so the form may or may not be
// parsed yet.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', submitCmtInit);
} else {
    submitCmtInit();
}
