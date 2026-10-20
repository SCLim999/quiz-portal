(function () {
  'use strict';

  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
  }

  function postJson(url, body) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body || {}),
    }).then(function (r) {
      return r.json().then(function (data) {
        if (!r.ok) throw new Error(data.error || 'Request failed');
        return data;
      });
    });
  }

  function imageSrc(url) {
    return /^https?:\/\//i.test(url) ? url : '../' + url;
  }

  // Sends a Word / Excel / CSV / text file to the server, which reads the questions out of it.
  function uploadQuestionFile(file) {
    const form = new FormData();
    form.append('file', file);
    form.append('csrf', document.getElementById('import-csrf').value);
    return fetch('../api/import_parse.php', { method: 'POST', body: form }).then(function (r) {
      return r.json().then(function (data) {
        if (!r.ok) throw new Error(data.error || 'Could not read that file.');
        return data;
      });
    });
  }

  // Dashboard: read the file, then open the quiz editor with the questions filled in for review.
  const importBtn = document.getElementById('import-btn');
  if (importBtn && !document.getElementById('questions-list')) {
    importBtn.addEventListener('click', function () {
      const status = document.getElementById('import-status');
      const file = document.getElementById('import-file').files[0];
      status.className = '';
      if (!file) { status.textContent = 'Choose a file first.'; status.className = 'error'; return; }
      importBtn.disabled = true;
      status.textContent = 'Reading the file…';
      uploadQuestionFile(file)
        .then(function (data) {
          try { sessionStorage.setItem('qp_import', JSON.stringify(data)); } catch (e) { throw new Error('Your browser blocked saving the questions. Open the quiz editor and use "Upload questions from a file" there.'); }
          window.location.href = 'quiz_edit.php?import=1';
        })
        .catch(function (err) {
          status.textContent = err.message;
          status.className = 'error';
          importBtn.disabled = false;
        });
    });
  }

  // ── Quiz editor (admin/quiz_edit.php) ──
  const questionsList = document.getElementById('questions-list');
  if (questionsList) {
    const LETTERS = ['a', 'b', 'c', 'd'];

    function optionField(letter, value) {
      return (
        '<div class="option-field opt-' + letter + '" data-letter="' + letter + '">' +
        '<span class="dot"></span>' +
        '<input type="text" class="q-opt-' + letter + '" placeholder="Option ' + letter.toUpperCase() + '" value="' + escapeHtml(value) + '">' +
        '</div>'
      );
    }

    function addQuestionBlock(data) {
      data = data || {};
      const type = data.type || 'mcq';
      const set = data.correct_set || data.correct_option || 'a';
      const block = document.createElement('div');
      block.className = 'question-block';
      block.innerHTML =
        '<div class="qb-header">' +
        '<span class="qnum"></span>' +
        '<button type="button" class="btn btn-secondary btn-sm remove-question">Remove</button>' +
        '</div>' +
        '<div class="qb-top">' +
        '<div><label>Type</label><select class="q-type">' +
        '<option value="mcq">Multiple choice</option>' +
        '<option value="tf">True / False</option>' +
        '<option value="multi">Select all that apply</option>' +
        '</select></div>' +
        '</div>' +
        '<label>Question text</label>' +
        '<input type="text" class="q-text" value="' + escapeHtml(data.question_text) + '">' +
        '<div class="qb-image">' +
        '<input type="text" class="q-image" placeholder="Picture (optional): paste an https:// link or upload" value="' + escapeHtml(data.image_url) + '">' +
        '<label class="btn btn-secondary btn-sm upload-btn">Upload<input type="file" class="q-file" accept="image/png,image/jpeg,image/gif,image/webp" hidden></label>' +
        '<img class="q-preview" alt="" hidden>' +
        '</div>' +
        '<div class="option-grid">' + LETTERS.map(function (l) { return optionField(l, data['option_' + l]); }).join('') + '</div>' +
        '<div class="timelimit-row">' +
        '<span class="c-single"><label style="margin:0;">Correct answer</label>' +
        '<select class="q-correct">' + LETTERS.map(function (l) { return '<option value="' + l + '">' + l.toUpperCase() + '</option>'; }).join('') + '</select></span>' +
        '<span class="c-tf"><label style="margin:0;">Correct answer</label>' +
        '<select class="q-correct-tf"><option value="a">True</option><option value="b">False</option></select></span>' +
        '<span class="c-multi"><label style="margin:0;">Correct answers</label>' +
        LETTERS.map(function (l) { return '<label class="chk"><input type="checkbox" class="q-correct-multi" value="' + l + '"> ' + l.toUpperCase() + '</label>'; }).join('') + '</span>' +
        '<label style="margin:0 0 0 18px;">Time limit (sec)</label>' +
        '<input type="number" class="q-time" min="5" max="120" value="' + (data.time_limit_seconds || 20) + '">' +
        '</div>' +
        '<label>Explanation <span class="hint-inline">(optional, shown to everyone after the answer is revealed)</span></label>' +
        '<textarea class="q-explanation" rows="2" maxlength="600">' + escapeHtml(data.explanation) + '</textarea>';
      questionsList.appendChild(block);

      block.querySelector('.q-type').value = type;
      block.querySelector('.q-correct').value = type === 'mcq' ? set[0] : 'a';
      block.querySelector('.q-correct-tf').value = type === 'tf' ? set[0] : 'a';
      block.querySelectorAll('.q-correct-multi').forEach(function (c) { c.checked = type === 'multi' && set.indexOf(c.value) !== -1; });
      applyType(block);
      refreshPreview(block);
      renumber();

      block.querySelector('.q-type').addEventListener('change', function () { applyType(block); });
      block.querySelector('.remove-question').addEventListener('click', function () { block.remove(); renumber(); });
      block.querySelector('.q-image').addEventListener('input', function () { refreshPreview(block); });
      block.querySelector('.q-file').addEventListener('change', function (e) { uploadPicture(block, e.target); });
      return block;
    }

    function applyType(block) {
      const type = block.querySelector('.q-type').value;
      block.querySelector('.c-single').style.display = type === 'mcq' ? '' : 'none';
      block.querySelector('.c-tf').style.display = type === 'tf' ? '' : 'none';
      block.querySelector('.c-multi').style.display = type === 'multi' ? '' : 'none';
      block.querySelectorAll('.option-field').forEach(function (f) {
        const letter = f.dataset.letter;
        const input = f.querySelector('input');
        if (type === 'tf') {
          f.style.display = letter === 'a' || letter === 'b' ? '' : 'none';
          input.readOnly = true;
          if (letter === 'a') input.value = 'True';
          if (letter === 'b') input.value = 'False';
        } else {
          if (input.readOnly) input.value = '';
          input.readOnly = false;
          f.style.display = '';
        }
      });
    }

    function refreshPreview(block) {
      const url = block.querySelector('.q-image').value.trim();
      const img = block.querySelector('.q-preview');
      if (url) { img.src = imageSrc(url); img.hidden = false; } else { img.hidden = true; img.removeAttribute('src'); }
    }

    function uploadPicture(block, fileInput) {
      const file = fileInput.files[0];
      if (!file) return;
      const status = document.getElementById('save-status');
      const form = new FormData();
      form.append('image', file);
      status.textContent = 'Uploading picture…';
      status.className = '';
      fetch('../api/upload_image.php', { method: 'POST', body: form })
        .then(function (r) { return r.json().then(function (d) { if (!r.ok) throw new Error(d.error || 'Upload failed'); return d; }); })
        .then(function (d) {
          block.querySelector('.q-image').value = d.url;
          refreshPreview(block);
          status.textContent = '';
        })
        .catch(function (err) { status.textContent = err.message; status.className = 'error'; })
        .then(function () { fileInput.value = ''; });
    }

    function renumber() {
      questionsList.querySelectorAll('.question-block').forEach(function (block, i) {
        block.querySelector('.qnum').textContent = 'Question ' + (i + 1);
      });
    }

    function collectBlock(block) {
      const type = block.querySelector('.q-type').value;
      let set;
      if (type === 'mcq') set = block.querySelector('.q-correct').value;
      else if (type === 'tf') set = block.querySelector('.q-correct-tf').value;
      else set = Array.prototype.filter.call(block.querySelectorAll('.q-correct-multi'), function (c) { return c.checked; }).map(function (c) { return c.value; }).join('');
      return {
        type: type,
        question_text: block.querySelector('.q-text').value.trim(),
        image_url: block.querySelector('.q-image').value.trim(),
        option_a: block.querySelector('.q-opt-a').value.trim(),
        option_b: block.querySelector('.q-opt-b').value.trim(),
        option_c: block.querySelector('.q-opt-c').value.trim(),
        option_d: block.querySelector('.q-opt-d').value.trim(),
        correct_set: set,
        time_limit_seconds: parseInt(block.querySelector('.q-time').value, 10) || 20,
        explanation: block.querySelector('.q-explanation').value.trim(),
      };
    }

    const initial = window.__INITIAL_QUESTIONS__ || [];
    if (initial.length) initial.forEach(addQuestionBlock);
    else addQuestionBlock();

    document.getElementById('add-question').addEventListener('click', function () { addQuestionBlock(); });

    document.getElementById('shuffle-questions').addEventListener('click', function () {
      const blocks = Array.prototype.slice.call(questionsList.children);
      for (let i = blocks.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        const t = blocks[i]; blocks[i] = blocks[j]; blocks[j] = t;
      }
      blocks.forEach(function (b) { questionsList.appendChild(b); });
      renumber();
    });

    // Questions read from an uploaded file: added to the editor for checking, with a note about anything that was skipped.
    function applyImport(data) {
      const blocks = questionsList.querySelectorAll('.question-block');
      if (blocks.length === 1 && !blocks[0].querySelector('.q-text').value.trim() && !blocks[0].querySelector('.q-opt-a').value.trim()) {
        blocks[0].remove(); // the empty starter question
      }
      data.questions.forEach(addQuestionBlock);
      renumber();
      const titleInput = document.getElementById('quiz-title');
      if (!titleInput.value.trim() && data.title) titleInput.value = data.title;
      const notice = document.getElementById('import-notice');
      const warnings = data.warnings || [];
      notice.innerHTML =
        '<div class="success">' + data.count + ' question' + (data.count === 1 ? '' : 's') + ' read from the file. Check them below, then press <strong>Save quiz</strong>.</div>' +
        (warnings.length
          ? '<div class="error"><strong>' + warnings.length + ' item' + (warnings.length === 1 ? ' was' : 's were') + ' skipped:</strong><ul>' +
            warnings.slice(0, 15).map(function (w) { return '<li>' + escapeHtml(w) + '</li>'; }).join('') +
            (warnings.length > 15 ? '<li>…and ' + (warnings.length - 15) + ' more</li>' : '') + '</ul></div>'
          : '');
      notice.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    // Arriving from the dashboard's "Import questions from a file".
    if (/[?&]import=1/.test(window.location.search)) {
      let stored = null;
      try { stored = JSON.parse(sessionStorage.getItem('qp_import') || 'null'); sessionStorage.removeItem('qp_import'); } catch (e) { /* ignore */ }
      if (stored && stored.questions) applyImport(stored);
    }

    // The editor's own "Upload questions from a file".
    document.getElementById('import-btn').addEventListener('click', function () {
      const btn = this;
      const status = document.getElementById('import-status');
      const file = document.getElementById('import-file').files[0];
      status.className = 'hint';
      if (!file) { status.textContent = 'Choose a file first.'; status.className = 'error'; return; }
      btn.disabled = true;
      status.textContent = 'Reading the file…';
      uploadQuestionFile(file)
        .then(function (data) {
          applyImport(data);
          status.textContent = data.count + ' added.';
          document.getElementById('import-file').value = '';
        })
        .catch(function (err) { status.textContent = err.message; status.className = 'error'; })
        .then(function () { btn.disabled = false; });
    });

    // Paste import: "Question | A | B | C | D | Correct | Seconds" or "Question | True".
    document.getElementById('paste-add').addEventListener('click', function () {
      const status = document.getElementById('paste-status');
      let added = 0;
      const skipped = [];
      document.getElementById('paste-box').value.split(/\r?\n/).forEach(function (line) {
        line = line.trim();
        if (!line) return;
        const parts = (line.indexOf('\t') !== -1 ? line.split('\t') : line.split('|')).map(function (p) { return p.trim(); });
        let q = null;
        if (parts.length === 2 && /^(true|false)$/i.test(parts[1])) {
          q = { type: 'tf', question_text: parts[0], correct_set: /^true$/i.test(parts[1]) ? 'a' : 'b', option_a: 'True', option_b: 'False' };
        } else if (parts.length >= 6 && /^[a-d]{1,4}$/i.test(parts[5])) {
          const letters = Array.from(new Set(parts[5].toLowerCase().split(''))).sort().join('');
          q = {
            type: letters.length > 1 ? 'multi' : 'mcq', question_text: parts[0],
            option_a: parts[1], option_b: parts[2], option_c: parts[3], option_d: parts[4],
            correct_set: letters, time_limit_seconds: parseInt(parts[6], 10) || 20,
          };
          if (!parts[0] || !parts[1] || !parts[2] || !parts[3] || !parts[4]) q = null;
        }
        if (q) { addQuestionBlock(q); added++; } else skipped.push(line.slice(0, 40));
      });
      status.textContent = added + ' added' + (skipped.length ? ', ' + skipped.length + ' line(s) not understood: ' + skipped.slice(0, 2).join(' | ') : '') + '.';
      if (added) document.getElementById('paste-box').value = '';
    });

    document.getElementById('quiz-form').addEventListener('submit', function (e) {
      e.preventDefault();
      const status = document.getElementById('save-status');
      status.textContent = '';
      status.className = '';

      const payload = {
        quiz_id: document.getElementById('quiz-id').value || null,
        title: document.getElementById('quiz-title').value.trim(),
        questions: Array.prototype.map.call(questionsList.querySelectorAll('.question-block'), collectBlock),
      };

      postJson('../api/quiz_save.php', payload)
        .then(function () { window.location.href = 'dashboard.php'; })
        .catch(function (err) { status.textContent = err.message; status.className = 'error'; });
    });
  }

  // ── Dashboard quiz actions (admin/dashboard.php) ──
  document.querySelectorAll('.delete-quiz-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const row = btn.closest('.quiz-row');
      const title = row.querySelector('.title').textContent;
      if (!window.confirm('Delete "' + title + '"? This also deletes its game history and scores.')) return;
      postJson('../api/quiz_delete.php', { quiz_id: row.dataset.quizId })
        .then(function () {
          row.remove();
          if (!document.querySelector('.quiz-row[data-quiz-id]')) window.location.reload();
        })
        .catch(function (err) { window.alert(err.message || 'Failed to delete quiz.'); });
    });
  });

  document.querySelectorAll('.duplicate-quiz-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      btn.disabled = true;
      postJson('../api/quiz_duplicate.php', { quiz_id: btn.closest('.quiz-row').dataset.quizId })
        .then(function (d) { window.location.href = 'quiz_edit.php?id=' + d.quiz_id; })
        .catch(function (err) { btn.disabled = false; window.alert(err.message); });
    });
  });

  // ── Question source: link / re-sync / unlink / generate (admin/dashboard.php) ──
  const sourceStatus = document.getElementById('source-status');

  function runSourceAction(btn, busyText, request, onDone) {
    const original = btn.textContent;
    btn.disabled = true;
    btn.textContent = busyText;
    sourceStatus.className = '';
    sourceStatus.textContent = 'Working… this can take up to 30 seconds, please wait.';
    request()
      .then(onDone)
      .catch(function (err) {
        if (err instanceof SyntaxError) err = new Error('The server sent an unexpected reply. Make sure api/source_link.php and includes/source.php are uploaded.');
        sourceStatus.className = 'error';
        sourceStatus.textContent = err.message;
        btn.disabled = false;
        btn.textContent = original;
      });
  }

  function linkSource(btn, url) {
    runSourceAction(btn, 'Reading course…', function () {
      return postJson('../api/source_link.php', { url: url });
    }, function () { window.location.reload(); });
  }

  const linkBtn = document.getElementById('source-link-btn');
  if (linkBtn) {
    linkBtn.addEventListener('click', function () { linkSource(linkBtn, document.getElementById('source-url').value); });
  }

  const relinkBtn = document.getElementById('source-relink-btn');
  if (relinkBtn) {
    relinkBtn.addEventListener('click', function () { linkSource(relinkBtn, relinkBtn.dataset.url); });
  }

  const unlinkBtn = document.getElementById('source-unlink-btn');
  if (unlinkBtn) {
    unlinkBtn.addEventListener('click', function () {
      if (!window.confirm('Unlink this source? Quizzes already created from it are kept.')) return;
      runSourceAction(unlinkBtn, 'Unlinking…', function () {
        return postJson('../api/source_unlink.php');
      }, function () { window.location.reload(); });
    });
  }

  const generateBtn = document.getElementById('source-generate-btn');
  if (generateBtn) {
    generateBtn.addEventListener('click', function () {
      runSourceAction(generateBtn, 'Generating…', function () {
        return postJson('../api/source_generate.php', {
          chapter: document.getElementById('gen-chapter').value,
          count: parseInt(document.getElementById('gen-count').value, 10) || 10,
          time_limit: parseInt(document.getElementById('gen-time').value, 10) || 20,
        });
      }, function (data) { window.location.href = 'quiz_edit.php?id=' + data.quiz_id; });
    });
  }
})();
