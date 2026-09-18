(function () {
  'use strict';

  function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
  }

  // ── Quiz editor (admin/quiz_edit.php) ──
  const questionsList = document.getElementById('questions-list');
  if (questionsList) {
    let questionCount = 0;

    function addQuestionBlock(data) {
      data = data || {};
      questionCount++;
      const n = questionCount;
      const block = document.createElement('div');
      block.className = 'question-block';
      block.dataset.index = n;
      block.innerHTML =
        '<div class="qb-header">' +
        '<span class="qnum">Question ' + n + '</span>' +
        '<button type="button" class="btn btn-secondary btn-sm remove-question">Remove</button>' +
        '</div>' +
        '<label>Question text</label>' +
        '<input type="text" class="q-text" required value="' + escapeHtml(data.question_text) + '">' +
        '<div class="option-grid">' +
        optionField('a', data.option_a) +
        optionField('b', data.option_b) +
        optionField('c', data.option_c) +
        optionField('d', data.option_d) +
        '</div>' +
        '<div class="timelimit-row">' +
        '<label style="margin:0;">Correct answer</label>' +
        correctSelect(data.correct_option || 'a') +
        '<label style="margin:0 0 0 18px;">Time limit (sec)</label>' +
        '<input type="number" class="q-time" min="5" max="120" value="' + (data.time_limit_seconds || 20) + '">' +
        '</div>';
      questionsList.appendChild(block);
      block.querySelector('.remove-question').addEventListener('click', function () {
        block.remove();
        renumber();
      });
    }

    function optionField(letter, value) {
      return (
        '<div class="option-field opt-' + letter + '">' +
        '<span class="dot"></span>' +
        '<input type="text" class="q-opt-' + letter + '" placeholder="Option ' + letter.toUpperCase() + '" required value="' + escapeHtml(value) + '">' +
        '</div>'
      );
    }

    function correctSelect(selected) {
      let html = '<select class="q-correct">';
      ['a', 'b', 'c', 'd'].forEach(function (letter) {
        html += '<option value="' + letter + '"' + (letter === selected ? ' selected' : '') + '>' + letter.toUpperCase() + '</option>';
      });
      html += '</select>';
      return html;
    }

    function renumber() {
      questionsList.querySelectorAll('.question-block').forEach(function (block, i) {
        block.querySelector('.qnum').textContent = 'Question ' + (i + 1);
      });
    }

    const initial = window.__INITIAL_QUESTIONS__ || [];
    if (initial.length) {
      initial.forEach(addQuestionBlock);
    } else {
      addQuestionBlock();
    }

    document.getElementById('add-question').addEventListener('click', function () {
      addQuestionBlock();
    });

    document.getElementById('quiz-form').addEventListener('submit', function (e) {
      e.preventDefault();
      const status = document.getElementById('save-status');
      status.textContent = '';
      status.className = '';

      const questions = [];
      questionsList.querySelectorAll('.question-block').forEach(function (block) {
        questions.push({
          question_text: block.querySelector('.q-text').value.trim(),
          option_a: block.querySelector('.q-opt-a').value.trim(),
          option_b: block.querySelector('.q-opt-b').value.trim(),
          option_c: block.querySelector('.q-opt-c').value.trim(),
          option_d: block.querySelector('.q-opt-d').value.trim(),
          correct_option: block.querySelector('.q-correct').value,
          time_limit_seconds: parseInt(block.querySelector('.q-time').value, 10) || 20,
        });
      });

      const payload = {
        quiz_id: document.getElementById('quiz-id').value || null,
        title: document.getElementById('quiz-title').value.trim(),
        questions: questions,
      };

      fetch('../api/quiz_save.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      })
        .then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
        .then(function (res) {
          if (!res.ok) throw new Error(res.data.error || 'Failed to save quiz');
          window.location.href = 'dashboard.php';
        })
        .catch(function (err) {
          status.textContent = err.message;
          status.className = 'error';
        });
    });
  }

  // ── Dashboard delete buttons (admin/dashboard.php) ──
  document.querySelectorAll('.delete-quiz-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const row = btn.closest('.quiz-row');
      const quizId = row.dataset.quizId;
      const title = row.querySelector('.title').textContent;
      if (!window.confirm('Delete "' + title + '"? This also deletes any games and scores for it.')) return;

      fetch('../api/quiz_delete.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ quiz_id: quizId }),
      })
        .then(function (r) { return r.json(); })
        .then(function () { row.remove(); })
        .catch(function () { window.alert('Failed to delete quiz.'); });
    });
  });
})();
