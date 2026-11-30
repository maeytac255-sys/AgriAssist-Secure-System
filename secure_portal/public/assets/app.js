'use strict';

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-captcha-refresh]').forEach((button) => {
    button.addEventListener('click', async () => {
      const container = button.closest('.captcha');
      const image = container && container.querySelector('[data-captcha-image]');
      const token = container && container.querySelector('input[name="captcha_token"]');
      const answer = container && container.querySelector('input[name="captcha_answer"]');
      const form = container && container.closest('form');
      const csrf = form && form.querySelector('input[name="csrf_token"]');
      const status = container && container.querySelector('[data-captcha-status]');
      if (!image || !token || !csrf || !status) return;

      button.disabled = true;
      status.textContent = 'Refreshing the CAPTCHA image…';
      try {
        const response = await fetch('?page=captcha-refresh', {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
          },
          body: new URLSearchParams({ csrf_token: csrf.value }),
          credentials: 'same-origin',
        });
        if (!response.ok) throw new Error('CAPTCHA refresh was rejected.');
        const result = await response.json();
        if (!result || typeof result.token !== 'string' || !result.token
          || typeof result.image_url !== 'string' || !result.image_url) {
          throw new Error('The server returned an invalid CAPTCHA challenge.');
        }
        const refreshedImage = new URL(result.image_url, window.location.href);
        refreshedImage.searchParams.set('_', String(Date.now()));
        const imageReady = new Promise((resolve, reject) => {
          image.onload = resolve;
          image.onerror = () => reject(new Error('The new CAPTCHA image could not be displayed.'));
        });
        image.src = refreshedImage.toString();
        await imageReady;
        token.value = result.token;
        if (answer) answer.value = '';
        status.textContent = 'A new image is ready. Enter the 6 characters shown.';
      } catch (error) {
        status.textContent = error instanceof Error && error.message
          ? error.message
          : 'The image could not be refreshed. Reload the page and try again.';
      } finally {
        button.disabled = false;
      }
    });
  });

  document.querySelectorAll('[data-toggle-password], .auth-layout input[type="password"] + button').forEach((button) => {
    button.addEventListener('click', () => {
      const input = button.dataset.togglePassword
        ? document.getElementById(button.dataset.togglePassword)
        : button.previousElementSibling;
      if (!input) return;
      input.type = input.type === 'password' ? 'text' : 'password';
      const label = input.type === 'password' ? 'Show password' : 'Hide password';
      button.textContent = button.classList.contains('password-toggle') ? (input.type === 'password' ? '◉' : '◎') : label;
      button.setAttribute('aria-label', label);
      button.title = label;
    });
  });

  const username = document.querySelector('[data-username-check]');
  const status = document.getElementById('username-status');
  if (username && status) {
    let timer;
    username.addEventListener('input', () => {
      window.clearTimeout(timer);
      const value = username.value.trim();
      if (!value) {
        status.textContent = '';
        return;
      }
      timer = window.setTimeout(async () => {
        try {
          const response = await fetch(`?page=username-check&username=${encodeURIComponent(value)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
          });
          if (!response.ok) throw new Error('Username availability could not be checked.');
          const result = await response.json();
          status.textContent = result.message;
          status.className = `helper ${result.available ? 'success' : 'error'}`;
        } catch (_error) {
          status.textContent = 'Username availability could not be checked. The server will validate it when submitted.';
          status.className = 'helper';
        }
      }, 350);
    });
  }

  const province = document.querySelector('input[name="province"]');
  if (province) {
    const provincePattern = /^\p{Lu}\p{L}*(?: (?:del|de|la|los|\p{Lu}\p{L}*))*$/u;
    const validateProvince = () => {
      province.setCustomValidity(
        province.value === ''
          || (province.value === province.value.trim() && provincePattern.test(province.value))
          ? ''
          : 'Province must use title case and contain only letters and single spaces; lowercase connecting words del, de, la, and los are allowed.',
      );
    };
    province.addEventListener('input', validateProvince);
    validateProvince();
  }

  const questionSelects = Array.from(document.querySelectorAll('select[name^="question_"]'));
  const updateQuestionOptions = () => {
    const selected = questionSelects.map((select) => select.value).filter(Boolean);
    questionSelects.forEach((select) => {
      Array.from(select.options).forEach((option) => {
        option.disabled = Boolean(option.value && option.value !== select.value && selected.includes(option.value));
      });
    });
  };
  questionSelects.forEach((select) => select.addEventListener('change', updateQuestionOptions));
  updateQuestionOptions();

  const password = document.querySelector('input[name="password"]');
  const strength = document.getElementById('password-strength');
  if (password && strength) {
    const updatePasswordStrength = () => {
      const value = password.value;
      const types = [
        /[a-z]/.test(value),
        /[A-Z]/.test(value),
        /\d/.test(value),
        /[^A-Za-z0-9]/.test(value),
      ].filter(Boolean).length;
      const level = value.length >= 8 && types >= 3
        ? (value.length >= 14 && types === 4 ? 'strong' : 'medium')
        : 'weak';
      strength.textContent = `Password strength: ${level[0].toUpperCase()}${level.slice(1)}`;
      strength.className = `helper strength-${level}`;
      password.setCustomValidity(level === 'weak' && value.length > 0
        ? 'Password is weak. Use at least 8 characters and three character types.'
        : '');
    };
    password.addEventListener('input', updatePasswordStrength);
    updatePasswordStrength();
  }

  const body = document.body;
  const timeout = Number(body.dataset.idleSeconds || 0);
  const remaining = Number(body.dataset.idleRemaining || timeout);
  if (timeout > 0 && remaining > 0) {
    const warning = document.getElementById('idle-warning');
    window.setTimeout(() => {
      if (warning) warning.classList.remove('hidden');
    }, Math.max(0, remaining - 60) * 1000);
    window.setTimeout(() => {
      const form = document.createElement('form');
      form.method = 'post';
      form.action = '?page=logout';
      const token = document.querySelector('input[name="csrf_token"]');
      if (token) {
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'csrf_token';
        hidden.value = token.value;
        form.appendChild(hidden);
        document.body.appendChild(form);
        form.submit();
      } else {
        window.location.assign('?page=login');
      }
    }, remaining * 1000);
  }

  const lockout = document.getElementById('lockout-countdown');
  if (lockout) {
    let seconds = Number(lockout.dataset.lockSeconds || 0);
    const timer = window.setInterval(() => {
      seconds -= 1;
      if (seconds <= 0) {
        window.clearInterval(timer);
        window.location.reload();
        return;
      }
      const label = lockout.querySelector('strong');
      if (label) label.textContent = String(seconds);
    }, 1000);
  }
});
