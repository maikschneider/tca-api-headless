// The browser side of a form: begins an interaction with TYPO3 directly (CORS),
// renders its current page and handles every answer of the interaction
// protocol. Nothing of an interaction is part of the server-rendered page,
// which may be cached.
import createClient from 'openapi-fetch';
import type {
  HeadlessFormsCompleted,
  HeadlessFormsElement,
  HeadlessFormsError,
  HeadlessFormsFailed,
  HeadlessFormsInteraction,
  HeadlessFormsProcessing,
  paths,
} from '../api/schema';

type Answer = HeadlessFormsInteraction | HeadlessFormsCompleted | HeadlessFormsFailed | HeadlessFormsProcessing | HeadlessFormsError;

const texts = {
  en: {
    loading: 'Loading the form…',
    sending: 'Sending…',
    unavailable: 'The form is not available.',
    expired: 'The form expired and was reloaded. Please check your entries and send it again.',
    changed: 'The form changed meanwhile and was reloaded. Please check your entries and send it again.',
    failed: 'Your message could not be processed.',
    partial: 'Your message was processed only in part. Please do not send it again; contact us another way if needed.',
    offline: 'The connection was lost. Please send the form again.',
  },
  de: {
    loading: 'Das Formular wird geladen…',
    sending: 'Wird gesendet…',
    unavailable: 'Das Formular ist nicht verfügbar.',
    expired: 'Das Formular ist abgelaufen und wurde neu geladen. Bitte prüfen Sie Ihre Eingaben und senden Sie es erneut.',
    changed: 'Das Formular wurde inzwischen geändert und neu geladen. Bitte prüfen Sie Ihre Eingaben und senden Sie es erneut.',
    failed: 'Ihre Nachricht konnte nicht verarbeitet werden.',
    partial: 'Ihre Nachricht wurde nur teilweise verarbeitet. Bitte senden Sie sie nicht erneut, sondern kontaktieren Sie uns bei Bedarf auf anderem Weg.',
    offline: 'Die Verbindung wurde unterbrochen. Bitte senden Sie das Formular erneut.',
  },
};

const resumeAttempts = 10;

class TcaForm extends HTMLElement {
  private client!: ReturnType<typeof createClient<paths>>;
  private uid = 0;
  private texts = texts.en;
  private interaction: HeadlessFormsInteraction | null = null;
  private notice = '';

  connectedCallback(): void {
    const language = document.documentElement.lang === 'de' ? 'de' : 'en';
    this.texts = texts[language];
    this.uid = Number(this.dataset.uid);
    // The visitor's TYPO3 session is irrelevant here: forms of the demo are public.
    this.client = createClient<paths>({ baseUrl: (this.dataset.api ?? '') + (language === 'de' ? '/de' : '') });
    this.status(this.texts.loading);
    void this.begin();
  }

  private async begin(values: Record<string, string> = {}): Promise<void> {
    // A network or CORS failure throws, a refused form answers without data.
    const { data } = await this.client.GET('/_api/headless_forms/{uid}', { params: { path: { uid: this.uid } } }).catch(() => ({ data: undefined }));
    if (data === undefined) {
      this.status(this.texts.unavailable);
      return;
    }
    for (const [name, value] of Object.entries(values)) {
      if (name in data.values) {
        data.values[name] = value;
      }
    }
    this.render(data);
  }

  private async submit(form: HTMLFormElement): Promise<void> {
    const interaction = this.interaction;
    if (interaction === null) {
      return;
    }
    const values: Record<string, string> = {};
    for (const [name, value] of new FormData(form)) {
      values[name] = String(value);
    }
    if (interaction.definition.honeypot !== null) {
      values[interaction.definition.honeypot] = '';
    }
    form.querySelector('button')?.setAttribute('disabled', '');
    this.notice = '';
    this.setAttribute('aria-busy', 'true');
    // One requestId per attempt: a retry after a lost answer gets the stored result.
    const requestId = crypto.randomUUID();
    const body = {
      protocolVersion: 1 as const,
      form: this.uid,
      state: interaction.state,
      expectedRevision: interaction.revision,
      action: 'submit' as const,
      requestId,
      values,
    };
    let answer: Answer;
    try {
      answer = await this.post(body);
    } catch {
      answer = await this.resume(interaction.state).catch(() => {
        this.notice = this.texts.offline;
        return interaction;
      });
    }
    this.removeAttribute('aria-busy');
    await this.handle(answer, values);
  }

  private async post(body: paths['/_api/headless_forms']['post']['requestBody']['content']['application/json']): Promise<Answer> {
    const { data, error } = await this.client.POST('/_api/headless_forms', { body });
    const answer = data ?? error;
    if (answer === undefined) {
      throw new Error('No answer');
    }

    return answer;
  }

  private resume(state: string): Promise<Answer> {
    return this.post({ protocolVersion: 1, form: this.uid, state, intent: 'resume' });
  }

  private async handle(answer: Answer, values: Record<string, string>): Promise<void> {
    for (let attempt = 0; answer.status === 'processing' && attempt < resumeAttempts; attempt++) {
      this.status(this.texts.sending);
      await new Promise((resolve) => setTimeout(resolve, answer.status === 'processing' ? answer.pollAfterSeconds * 1000 : 0));
      answer = await this.resume(answer.state);
    }

    switch (answer.status) {
      case 'active':
        this.render(answer);
        return;
      case 'completed':
        if (answer.completion.navigation !== null) {
          const target = new URL(answer.completion.navigation.url);
          window.location.replace(target.origin === new URL(this.dataset.api ?? '').origin ? target.pathname + target.search + target.hash : target.href);
          return;
        }
        this.status(answer.completion.message?.text ?? '', 'completed');
        return;
      case 'failed':
        this.status(answer.outcome === 'partial' ? this.texts.partial : this.texts.failed, 'failed');
        return;
      case 'processing':
        this.status(this.texts.sending);
        return;
      case 'error':
        if (answer.code === 'interaction_expired' || answer.code === 'definition_changed') {
          this.notice = answer.code === 'interaction_expired' ? this.texts.expired : this.texts.changed;
          await this.begin(values);
          return;
        }
        if (answer.code === 'revision_conflict' && this.interaction !== null) {
          // Another tab sent this interaction meanwhile: show where it stands.
          await this.handle(await this.resume(this.interaction.state), values);
          return;
        }
        this.status(`${this.texts.failed} (${answer.code})`, 'failed');
    }
  }

  private render(interaction: HeadlessFormsInteraction): void {
    this.interaction = interaction;
    const form = document.createElement('form');
    form.noValidate = true;
    if (this.notice !== '') {
      form.append(this.paragraph(this.notice, 'notice'));
    }
    form.append(...interaction.definition.elements.map((element) => this.element(element, interaction)));
    const button = document.createElement('button');
    button.type = 'submit';
    button.textContent = interaction.actions[0]?.label ?? 'Submit';
    form.append(button);
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      void this.submit(form);
    });
    this.replaceChildren(form);

    const invalid = form.querySelector<HTMLElement>('[aria-invalid="true"]');
    (invalid ?? (this.notice !== '' ? form.querySelector<HTMLElement>('.notice') : null))?.focus();
  }

  private element(element: HeadlessFormsElement, interaction: HeadlessFormsInteraction): HTMLElement {
    if (element.type === 'Fieldset' || element.type === 'GridRow' || element.type === 'GridColumn') {
      const container = document.createElement(element.type === 'Fieldset' ? 'fieldset' : 'div');
      container.className = element.type;
      if (element.type === 'Fieldset' && element.label !== '') {
        const legend = document.createElement('legend');
        legend.textContent = element.label;
        container.append(legend);
      }
      container.append(...element.children.map((child) => this.element(child, interaction)));

      return container;
    }

    const id = `form-${this.uid}-${element.id}`;
    const wrapper = document.createElement('div');
    wrapper.className = 'field';
    const label = document.createElement('label');
    label.htmlFor = id;
    label.textContent = element.label + (element.required ? ' *' : '');
    wrapper.append(label);

    let control: HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;
    if (element.type === 'SingleSelect') {
      control = document.createElement('select');
      const options = element.prompt === null ? [] : [{ value: '', label: element.prompt }];
      for (const option of [...options, ...element.options]) {
        control.append(new Option(option.label, option.value));
      }
    } else {
      control = document.createElement(element.type === 'Textarea' ? 'textarea' : 'input');
      if (control instanceof HTMLInputElement) {
        control.type = element.type === 'Email' ? 'email' : 'text';
      }
      if (element.placeholder !== null) control.placeholder = element.placeholder;
      if (element.minLength !== null) control.minLength = element.minLength;
      if (element.maxLength !== null) control.maxLength = element.maxLength;
    }
    control.id = id;
    control.name = element.id;
    control.required = element.required;
    control.value = interaction.values[element.id] ?? '';
    wrapper.append(control);

    const describedBy: string[] = [];
    if (element.description !== null) {
      const description = this.paragraph(element.description, 'description');
      description.id = `${id}-description`;
      describedBy.push(description.id);
      wrapper.append(description);
    }
    const errors = interaction.fieldErrors.filter((error) => error.path.join('.') === element.id);
    if (errors.length > 0) {
      const error = this.paragraph(errors.map((fieldError) => fieldError.message).join(' '), 'error');
      error.id = `${id}-error`;
      describedBy.push(error.id);
      control.setAttribute('aria-invalid', 'true');
      wrapper.append(error);
    }
    if (describedBy.length > 0) {
      control.setAttribute('aria-describedby', describedBy.join(' '));
    }

    return wrapper;
  }

  private status(text: string, kind = 'status'): void {
    const paragraph = this.paragraph(text, kind);
    paragraph.setAttribute('role', kind === 'failed' ? 'alert' : 'status');
    this.replaceChildren(paragraph);
    if (kind !== 'status') {
      paragraph.focus();
    }
  }

  private paragraph(text: string, className: string): HTMLParagraphElement {
    const paragraph = document.createElement('p');
    paragraph.className = className;
    paragraph.textContent = text;
    paragraph.tabIndex = -1;

    return paragraph;
  }
}

customElements.define('tca-form', TcaForm);
