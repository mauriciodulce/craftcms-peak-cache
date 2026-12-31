const TOKEN = 'input[data-peak-cache-token]';
const waiting = new WeakMap();

const getJson = async (url) => {
   const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });

   if (!response.ok) {
      throw new Error(`${response.status}`);
   }

   return response.json();
};

// The session of a form that stays open for longer could be over.
const LIFETIME = 30 * 60 * 1000;

const isReady = (form) => form.querySelector(TOKEN).value !== '' && Date.now() - waiting.get(form)?.at < LIFETIME;

// A token starts a session, and a visitor with a session gets no saved pages: only ask for it when somebody uses the form.
const prepare = (form) => {
   if (!waiting.has(form) || Date.now() - waiting.get(form).at >= LIFETIME) {
      const input = form.querySelector(TOKEN);
      const request = getJson(input.dataset.peakCacheToken)
         .then(({ token }) => {
            form.querySelectorAll(TOKEN).forEach((field) => (field.value = token));
         })
         .catch((error) => {
            waiting.delete(form);
            throw error;
         });

      waiting.set(form, { at: Date.now(), request });
   }

   return waiting.get(form).request;
};

const formOf = (event) => {
   const form = event.target instanceof Element ? event.target.closest('form') : null;

   return form?.querySelector(TOKEN) ? form : null;
};

document.addEventListener('focusin', (event) => {
   const form = formOf(event);

   if (form) {
      prepare(form).catch(() => {});
   }
});

document.addEventListener(
   'submit',
   (event) => {
      const form = formOf(event);

      if (!form || isReady(form)) {
         return;
      }

      event.preventDefault();
      event.stopImmediatePropagation();
      const { submitter } = event;

      // Without a token the server refuses the form and says why.
      prepare(form)
         .then(() => form.requestSubmit(submitter))
         .catch(() => HTMLFormElement.prototype.submit.call(form));
   },
   true,
);

const include = async (element) => {
   try {
      const { html } = await getJson(element.dataset.peakCacheInclude);
      element.innerHTML = html;
      element.dispatchEvent(new CustomEvent('peak-cache:included', { bubbles: true }));
   } catch {
      element.dispatchEvent(new CustomEvent('peak-cache:failed', { bubbles: true }));
   } finally {
      element.removeAttribute('aria-busy');
   }
};

document.querySelectorAll('[data-peak-cache-include]').forEach(include);
