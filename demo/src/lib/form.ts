// The browser side of a form: begins an interaction with TYPO3 directly (CORS),
// renders its current page and handles every answer of the interaction
// protocol. Nothing of an interaction is part of the server-rendered page,
// which may be cached.
import createClient from 'openapi-fetch';
import type {
  HeadlessFormsAction,
  HeadlessFormsCompleted,
  HeadlessFormsElement,
  HeadlessFormsError,
  HeadlessFormsFailed,
  HeadlessFormsFlashMessageFinisherResult,
  HeadlessFormsInteraction,
  HeadlessFormsProcessing,
  HeadlessFormsSubmittedValues,
  HeadlessFormsSummaryEntry,
  HeadlessFormsUpload,
  HeadlessFormsValues,
  paths,
} from '../api/schema';
import { portableText, spans } from './portable-text';

type Answer = HeadlessFormsInteraction | HeadlessFormsCompleted | HeadlessFormsFailed | HeadlessFormsProcessing | HeadlessFormsError;

type Field = Exclude<HeadlessFormsElement, { type: 'Fieldset' | 'GridRow' | 'GridColumn' | 'StaticText' | 'ContentElement' }>;

// A content element of a form or its confirmation, with what the browser
// renders of page content: its header and its text. The page's blocks render
// on the server and are not part of this bundle.
function contentElement(content: HeadlessFormsCompleted['completion']['content'][number]): HTMLElement {
  const element = document.createElement('div');
  element.className = 'content-element';
  if ('header' in content && content.header !== undefined && content.header !== '') {
    const heading = document.createElement('h4');
    heading.textContent = content.header;
    element.append(heading);
  }
  if (content.CType === 'text' || content.CType === 'textmedia' || content.CType === 'textpic') {
    element.append(...portableText(content.bodytext ?? []));
  }

  return element;
}

// What a field sends, like its native inputs: an unchecked checkbox an empty
// string, a radio group without choice nothing, a list each chosen option, an
// AdvancedPassword its password with the confirmation, an upload field the
// files it keeps and its new ones as parts of the request.
function fieldValue(field: Field, data: FormData, confirmation: string, files: Map<string, File>, held: HeadlessFormsUpload[], keeps: HTMLInputElement[]): Sent | null {
  const value = data.get(field.id);
  switch (field.type) {
    case 'MultiCheckbox':
    case 'MultiSelect':
      return data.getAll(field.id).map(String);
    case 'RadioButton':
      return value === null ? null : String(value);
    case 'AdvancedPassword':
      return { password: String(value ?? ''), confirmation };
    case 'FileUpload':
    case 'ImageUpload': {
      const added = data.getAll(field.id).filter((file): file is File => file instanceof File && file.name !== '');
      const kept = field.allowRemoval ? keeps.filter((keep) => keep.checked).map((keep) => ({ id: keep.value })) : held.map((file) => ({ id: file.id }));
      const parts = added.map((file) => {
        const part = `file${files.size + 1}`;
        files.set(part, file);
        return { part };
      });
      // A new file replaces that of a field of one file.
      return field.multiple ? [...kept, ...parts] : parts.length > 0 ? parts : kept;
    }
    case 'AcmeAddress':
      return Object.fromEntries(addressParts.map((part) => [part, String(data.get(`${field.id}.${part}`) ?? '')])) as Address;
    default:
      return value === null ? '' : String(value);
  }
}

// Values are nested along the valuePath of each field. Segments are own data
// properties only: a segment such as "__proto__" must never reach the prototype.
function own<T extends object>(node: T, key: string): T[keyof T] | undefined {
  return Object.hasOwn(node, key) ? node[key as keyof T] : undefined;
}

function put(node: object, key: string, value: unknown): void {
  Object.defineProperty(node, key, { value, enumerable: true, writable: true, configurable: true });
}

type Value = string | string[];

// A password with its confirmation, the files of an upload field, an address: sent only or answered as an object.
type Sent = Value | { password: string; confirmation: string } | ({ id: string } | { part: string })[] | Address;

// The value of the AcmeAddress element of the forms fixture, which an element
// adapter of that extension serves: a project's own element type.
type Address = { street: string; postalCode: string; city: string; country: string };

const addressParts = ['street', 'postalCode', 'city', 'country'] as const;

const addressLabels = { street: 'Street', postalCode: 'Postal code', city: 'City', country: 'Country' };

type Group = { [key: string]: unknown };

function isGroup(node: unknown): node is Group {
  return typeof node === 'object' && node !== null && !Array.isArray(node);
}

function isAddress(node: unknown): node is Address {
  return isGroup(node) && Object.keys(node).length === addressParts.length && addressParts.every((part) => typeof own(node, part) === 'string');
}

function nodeAt(values: HeadlessFormsValues | HeadlessFormsSubmittedValues, path: string[]): unknown {
  let node: unknown = values;
  for (const segment of path) {
    node = isGroup(node) ? own(node, segment) : undefined;
  }

  return node;
}

function valueAt(values: HeadlessFormsValues | HeadlessFormsSubmittedValues, path: string[]): Value | null {
  const node = nodeAt(values, path);

  return typeof node === 'string' || (Array.isArray(node) && node.every((item) => typeof item === 'string')) ? node : null;
}

// The files an upload field holds.
function uploadsAt(values: HeadlessFormsValues, path: string[]): HeadlessFormsUpload[] {
  const node = nodeAt(values, path);

  return Array.isArray(node) ? node.filter((item): item is HeadlessFormsUpload => isGroup(item) && typeof item.id === 'string') : [];
}

function setValueAt(values: HeadlessFormsSubmittedValues, path: string[], value: Sent): void {
  let node: Group = values;
  for (const segment of path.slice(0, -1)) {
    const child = own(node, segment);
    if (isGroup(child)) {
      node = child;
    } else {
      const group: HeadlessFormsSubmittedValues = {};
      put(node, segment, group);
      node = group;
    }
  }
  put(node, path[path.length - 1], value);
}

// The values of the fields that are still part of the form, e.g. after it was
// reloaded; files only with the answer that holds them.
function keep(values: HeadlessFormsValues, kept: HeadlessFormsSubmittedValues): HeadlessFormsValues {
  const merged = structuredClone(values);
  for (const [key, value] of Object.entries(kept)) {
    const current = own(merged, key);
    if (typeof value === 'string' && (current === null || typeof current === 'string')) {
      put(merged, key, value);
    } else if (Array.isArray(value) && value.every((item) => typeof item === 'string') && (current === null || (Array.isArray(current) && current.every((item) => typeof item === 'string')))) {
      put(merged, key, value);
    } else if (isGroup(value) && isGroup(current)) {
      put(merged, key, keep(current as HeadlessFormsValues, value as HeadlessFormsSubmittedValues));
    } else if (isAddress(value) && current === null) {
      // Answered like it is sent, unlike a password with its confirmation.
      put(merged, key, value);
    }
  }

  return merged;
}

const texts = {
  en: {
    loading: 'Loading the form…',
    sending: 'Sending…',
    unavailable: 'The form is not available.',
    expired: 'The form expired and was reloaded. Please check your entries and send it again.',
    changed: 'The form changed meanwhile and was reloaded. Please check your entries and send it again.',
    failed: 'Your message could not be processed.',
    partial: 'Your message may have been processed at least in part. Please do not send it again; contact us another way if needed.',
    offline: 'The connection was lost. Please send the form again.',
    invalid: 'Please check your entries: a value is not in the expected format.',
    upload: 'The file is too large, or the form takes no more files. Please choose another file or send the form without it.',
    confirmation: 'Repeat password',
    pending: 'Your message is still being processed. Please do not send it again.',
    check: 'Check again',
    completed: 'Thank you, your message was sent.',
  },
  de: {
    loading: 'Das Formular wird geladen…',
    sending: 'Wird gesendet…',
    unavailable: 'Das Formular ist nicht verfügbar.',
    expired: 'Das Formular ist abgelaufen und wurde neu geladen. Bitte prüfen Sie Ihre Eingaben und senden Sie es erneut.',
    changed: 'Das Formular wurde inzwischen geändert und neu geladen. Bitte prüfen Sie Ihre Eingaben und senden Sie es erneut.',
    failed: 'Ihre Nachricht konnte nicht verarbeitet werden.',
    partial: 'Ihre Nachricht wurde womöglich zumindest teilweise verarbeitet. Bitte senden Sie sie nicht erneut, sondern kontaktieren Sie uns bei Bedarf auf anderem Weg.',
    offline: 'Die Verbindung wurde unterbrochen. Bitte senden Sie das Formular erneut.',
    invalid: 'Bitte prüfen Sie Ihre Eingaben: Ein Wert hat nicht das erwartete Format.',
    upload: 'Die Datei ist zu groß, oder das Formular nimmt keine weiteren Dateien an. Bitte wählen Sie eine andere Datei oder senden Sie das Formular ohne sie.',
    confirmation: 'Passwort wiederholen',
    pending: 'Ihre Nachricht wird noch verarbeitet. Bitte senden Sie sie nicht erneut.',
    check: 'Erneut prüfen',
    completed: 'Vielen Dank, Ihre Nachricht wurde gesendet.',
  },
};

class TcaForm extends HTMLElement {
  private client!: ReturnType<typeof createClient<paths>>;
  private uid = 0;
  private texts = texts.en;
  private interaction: HeadlessFormsInteraction | null = null;
  private notice = '';
  // The fields of the current page.
  private fields: Field[] = [];

  // The confirmation input of each AdvancedPassword; unnamed, so no other field's name can match it.
  private confirmations = new Map<Field, HTMLInputElement>();

  // The checkboxes that keep the files of an upload field; unnamed like the confirmations.
  private keeps = new Map<Field, HTMLInputElement[]>();

  connectedCallback(): void {
    const language = document.documentElement.lang === 'de' ? 'de' : 'en';
    this.texts = texts[language];
    this.uid = Number(this.dataset.uid);
    // The visitor's TYPO3 session is irrelevant here: forms of the demo are public.
    this.client = createClient<paths>({ baseUrl: (this.dataset.api ?? '') + (this.dataset.languageBase ?? '') });
    this.status(this.texts.loading);
    void this.begin();
  }

  private async begin(values: HeadlessFormsSubmittedValues = {}): Promise<void> {
    // A network or CORS failure throws, a refused form answers without data; the demo never asks for a preview.
    const { data } = await this.client.GET('/_api/headless_forms/{uid}', { params: { path: { uid: this.uid } } }).catch(() => ({ data: undefined }));
    if (data === undefined || data.status !== 'active') {
      this.status(this.texts.unavailable);
      return;
    }
    this.render({ ...data, values: keep(data.values, values) });
  }

  private async submit(form: HTMLFormElement, action: HeadlessFormsAction['action']): Promise<void> {
    const interaction = this.interaction;
    if (interaction === null) {
      return;
    }
    const values: HeadlessFormsSubmittedValues = {};
    const data = new FormData(form);
    const files = new Map<string, File>();
    for (const field of this.fields) {
      const value = fieldValue(field, data, this.confirmations.get(field)?.value ?? '', files, uploadsAt(interaction.values, field.valuePath), this.keeps.get(field) ?? []);
      if (value !== null) {
        setValueAt(values, field.valuePath, value);
      }
    }
    if (interaction.definition.honeypot !== null) {
      values[interaction.definition.honeypot] = '';
    }
    for (const button of form.querySelectorAll('button')) {
      button.setAttribute('disabled', '');
    }
    this.notice = '';
    this.setAttribute('aria-busy', 'true');
    // One requestId per attempt: a retry after a lost answer gets the stored result.
    const requestId = crypto.randomUUID();
    const body = {
      protocolVersion: 1 as const,
      form: this.uid,
      state: interaction.state,
      expectedRevision: interaction.revision,
      action,
      requestId,
      values,
    };
    let answer: Answer;
    try {
      answer = await this.post(body, files);
    } catch {
      try {
        answer = await this.recover(interaction.state, interaction.revision, values);
      } catch {
        // Neither answer arrived: the submission may have run, so check again, never send again.
        this.removeAttribute('aria-busy');
        this.pending(interaction.state, values, interaction.revision);
        return;
      }
    }
    this.removeAttribute('aria-busy');
    await this.handle(answer, values);
  }

  // Where an interaction stands after a lost answer; still at the revision sent, the submission never arrived.
  private async recover(state: string, revision: number | null, values: HeadlessFormsSubmittedValues): Promise<Answer> {
    const answer = await this.resume(state);
    if (answer.status === 'active' && answer.revision === revision) {
      this.notice = this.texts.offline;
      return { ...answer, values: keep(answer.values, values) };
    }

    return answer;
  }

  // New files go as multipart, the submission as its part "payload".
  private async post(body: paths['/_api/headless_forms']['post']['requestBody']['content']['application/json'], files = new Map<string, File>()): Promise<Answer> {
    const { data, error } = await this.client.POST('/_api/headless_forms', {
      body,
      bodySerializer: files.size === 0 ? undefined : (submission) => {
        const multipart = new FormData();
        multipart.append('payload', JSON.stringify(submission));
        for (const [part, file] of files) {
          multipart.append(part, file);
        }
        return multipart;
      },
    });
    const answer = data ?? error;
    if (answer === undefined) {
      throw new Error('No answer');
    }

    return answer;
  }

  private resume(state: string): Promise<Answer> {
    return this.post({ protocolVersion: 1, form: this.uid, state, intent: 'resume' });
  }

  // Polls a running submission until it ends or its processing deadline passed.
  private async settle(answer: Answer): Promise<Answer> {
    while (answer.status === 'processing' && Date.now() < Date.parse(answer.processingDeadline) + answer.pollAfterSeconds * 1000) {
      this.status(this.texts.sending);
      await new Promise((resolve) => setTimeout(resolve, answer.status === 'processing' ? answer.pollAfterSeconds * 1000 : 0));
      answer = await this.resume(answer.state);
    }

    return answer;
  }

  private async handle(answer: Answer, values: HeadlessFormsSubmittedValues): Promise<void> {
    if (answer.status === 'processing') {
      const state = answer.state;
      try {
        answer = await this.settle(answer);
      } catch {
        this.pending(state, values);
        return;
      }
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
        this.complete(answer.completion);
        return;
      case 'failed':
        // Only "none" is certain: with "partial" or "unknown" something may have taken effect.
        this.status(answer.outcome === 'none' ? this.texts.failed : this.texts.partial, 'failed');
        return;
      case 'processing':
        this.pending(answer.state, values);
        return;
      case 'error':
        if (answer.code === 'interaction_expired' || answer.code === 'definition_changed') {
          this.notice = answer.code === 'interaction_expired' ? this.texts.expired : this.texts.changed;
          await this.begin(values);
          return;
        }
        if (answer.code === 'revision_conflict' && this.interaction !== null) {
          // Another tab sent this interaction meanwhile: show where it stands.
          const state = this.interaction.state;
          await this.resume(state).then((current) => this.handle(current, values), () => this.pending(state, values));
          return;
        }
        if ((answer.code === 'invalid_values' || answer.code === 'upload_too_large' || answer.code === 'too_many_uploads') && this.interaction !== null) {
          // Nothing ran, e.g. for a date not written in its format or a file too large: the page stays to correct it, without its old errors.
          this.notice = answer.code === 'invalid_values' ? this.texts.invalid : this.texts.upload;
          // The server still holds every file; those the visitor had let go stay unchecked.
          const dropped = [...this.keeps.values()].flat().filter((box) => !box.checked).map((box) => box.value);
          this.render({ ...this.interaction, values: keep(this.interaction.values, values), fieldErrors: [], formErrors: [] });
          for (const box of [...this.keeps.values()].flat()) {
            box.checked = !dropped.includes(box.value);
          }
          return;
        }
        this.status(`${this.texts.failed} (${answer.code})`, 'failed');
    }
  }

  // A run that has not ended yet, or could not be asked: offer to check again, never to send again.
  private pending(state: string, values: HeadlessFormsSubmittedValues, revision: number | null = null): void {
    this.status(this.texts.pending, 'notice');
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = this.texts.check;
    button.addEventListener('click', () => {
      void this.recover(state, revision, values).then((answer) => this.handle(answer, values), () => this.pending(state, values, revision));
    });
    this.append(button);
  }

  private render(interaction: HeadlessFormsInteraction): void {
    const previousStep = this.interaction?.definition.step.id ?? null;
    this.interaction = interaction;
    this.fields = [];
    this.confirmations = new Map();
    this.keeps = new Map();
    const form = document.createElement('form');
    form.noValidate = true;
    const step = document.createElement('h3');
    step.className = 'step';
    step.textContent = interaction.definition.step.label;
    step.tabIndex = -1;
    form.append(step);
    if (this.notice !== '') {
      form.append(this.paragraph(this.notice, 'notice'));
    }
    form.append(...interaction.definition.elements.map((element) => this.element(element, interaction)));
    if (interaction.definition.summary !== null) {
      form.append(this.summary(interaction.definition.summary));
    }
    const navigation = document.createElement('div');
    navigation.className = 'actions';
    for (const action of interaction.actions) {
      const button = document.createElement('button');
      // Enter submits with the submit button: back must not be one.
      button.type = action.action === 'back' ? 'button' : 'submit';
      button.textContent = action.label;
      if (action.action === 'back') {
        button.addEventListener('click', () => void this.submit(form, 'back'));
      }
      navigation.append(button);
    }
    form.append(navigation);
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      const forward = interaction.actions.find((action) => action.action !== 'back');
      if (forward !== undefined) {
        void this.submit(form, forward.action);
      }
    });
    this.replaceChildren(form);

    // Focus the first invalid field, a notice, or the heading of a new step.
    const invalid = form.querySelector<HTMLElement>('[aria-invalid="true"]');
    const notice = this.notice !== '' ? form.querySelector<HTMLElement>('.notice') : null;
    (invalid ?? notice ?? (previousStep !== null && previousStep !== interaction.definition.step.id ? step : null))?.focus();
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
    if (element.type === 'StaticText') {
      const text = document.createElement('div');
      text.className = 'static-text';
      if (element.label !== '') {
        const heading = document.createElement('h4');
        heading.textContent = element.label;
        text.append(heading);
      }
      text.append(...portableText(element.text));

      return text;
    }
    if (element.type === 'ContentElement') {
      return element.content === null ? document.createElement('div') : contentElement(element.content);
    }

    this.fields.push(element);
    // Numbered: IDs from identifiers could collide, e.g. a field "contact-0"
    // with the first option of a field "contact".
    const id = `form-${this.uid}-${this.fields.length}`;
    const value = valueAt(interaction.values, element.valuePath);
    const errors = interaction.fieldErrors.filter((error) => error.path.join('.') === element.valuePath.join('.'));
    if (element.type === 'Hidden') {
      // Sent back as it came: client input, validated on the server like any field.
      const hidden = document.createElement('div');
      hidden.className = 'hidden';
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = element.id;
      input.value = typeof value === 'string' ? value : '';
      hidden.append(input);
      if (errors.length > 0) {
        hidden.append(this.paragraph(errors.map((fieldError) => fieldError.message).join(' '), 'error'));
      }

      return hidden;
    }

    const text = element.label + (element.required ? ' *' : '');
    const label = (forId: string, content: string): HTMLLabelElement => {
      const label = document.createElement('label');
      label.htmlFor = forId;
      label.textContent = content;
      return label;
    };
    let wrapper: HTMLElement;
    const controls: (HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement)[] = [];
    if (element.type === 'RadioButton' || element.type === 'MultiCheckbox') {
      // A group of inputs, named by its legend.
      wrapper = document.createElement('fieldset');
      const legend = document.createElement('legend');
      legend.textContent = text;
      wrapper.append(legend);
      element.options.forEach((option, index) => {
        const input = document.createElement('input');
        input.type = element.type === 'RadioButton' ? 'radio' : 'checkbox';
        input.id = `${id}-${index}`;
        input.name = element.id;
        input.value = option.value;
        input.checked = Array.isArray(value) ? value.includes(option.value) : value === option.value;
        input.required = element.type === 'RadioButton' && element.required;
        const choice = document.createElement('div');
        choice.className = 'choice';
        choice.append(input, label(input.id, option.label));
        wrapper.append(choice);
        controls.push(input);
      });
    } else if (element.type === 'Checkbox') {
      wrapper = document.createElement('div');
      const input = document.createElement('input');
      input.type = 'checkbox';
      input.id = id;
      input.name = element.id;
      input.value = element.value;
      input.checked = value === element.value;
      input.required = element.required;
      // The rich label as phrasing content: its paragraphs as lines (form RTE presets produce no tables).
      const rich = document.createElement('label');
      rich.htmlFor = id;
      element.richLabel.forEach((block, index) => {
        if (index > 0) rich.append(document.createElement('br'));
        rich.append(...(block._type === 'block' ? spans(block) : block._type === 'code' ? [block.code] : []));
      });
      rich.append(element.required ? ' *' : '');
      wrapper.append(input, rich);
      wrapper.classList.add('choice');
      controls.push(input);
    } else if (element.type === 'AcmeAddress') {
      // One input per part of the address; an error of a part names its path below the field's.
      wrapper = document.createElement('fieldset');
      const legend = document.createElement('legend');
      legend.textContent = text;
      wrapper.append(legend);
      const address = nodeAt(interaction.values, element.valuePath);
      for (const part of addressParts) {
        const partId = `${id}-${part}`;
        const current = isGroup(address) && typeof address[part] === 'string' ? address[part] : '';
        let control: HTMLInputElement | HTMLSelectElement;
        if (part === 'country') {
          control = document.createElement('select');
          for (const country of ['', ...element.countries]) {
            control.append(new Option(country, country));
          }
          control.value = current;
        } else {
          control = document.createElement('input');
          control.value = current;
        }
        control.id = partId;
        control.name = `${element.id}.${part}`;
        const partErrors = interaction.fieldErrors.filter((error) => error.path.join('.') === [...element.valuePath, part].join('.'));
        const row = document.createElement('div');
        row.append(label(partId, addressLabels[part]), control);
        if (partErrors.length > 0) {
          const error = this.paragraph(partErrors.map((fieldError) => fieldError.message).join(' '), 'error');
          error.id = `${partId}-error`;
          control.setAttribute('aria-invalid', 'true');
          control.setAttribute('aria-describedby', error.id);
          row.append(error);
        }
        wrapper.append(row);
      }
    } else if (element.type === 'FileUpload' || element.type === 'ImageUpload') {
      // The files the field holds by name, with a checkbox to keep each where they may be removed; no preview.
      wrapper = document.createElement('div');
      wrapper.append(label(id, text));
      const held = uploadsAt(interaction.values, element.valuePath);
      if (held.length > 0) {
        const list = document.createElement('ul');
        list.className = 'uploads';
        held.forEach((file, index) => {
          const item = document.createElement('li');
          if (element.allowRemoval) {
            const keep = document.createElement('input');
            keep.type = 'checkbox';
            keep.id = `${id}-keep-${index}`;
            keep.value = file.id;
            keep.checked = true;
            item.append(keep, label(keep.id, file.name));
            controls.push(keep);
            this.keeps.set(element, [...(this.keeps.get(element) ?? []), keep]);
          } else {
            item.textContent = file.name;
          }
          list.append(item);
        });
        wrapper.append(list);
      }
      const input = document.createElement('input');
      input.type = 'file';
      input.id = id;
      input.name = element.id;
      input.multiple = element.multiple;
      input.accept = element.allowedMimeTypes.join(',');
      input.required = element.required && held.length === 0;
      wrapper.append(input);
      controls.push(input);
    } else {
      wrapper = document.createElement('div');
      wrapper.append(label(id, text));
      let control: HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;
      if (element.type === 'SingleSelect' || element.type === 'CountrySelect' || element.type === 'MultiSelect') {
        control = document.createElement('select');
        if (element.type === 'MultiSelect') {
          control.multiple = true;
          for (const option of element.options) {
            control.append(new Option(option.label, option.value, false, Array.isArray(value) && value.includes(option.value)));
          }
        } else {
          for (const option of [...(element.prompt === null ? [] : [{ value: '', label: element.prompt }]), ...element.options]) {
            control.append(new Option(option.label, option.value));
          }
          // Without a value the first option is chosen, like in the native select.
          if (typeof value === 'string') control.value = value;
        }
      } else if (element.type === 'Textarea') {
        control = document.createElement('textarea');
        if (element.placeholder !== null) control.placeholder = element.placeholder;
        if (element.minLength !== null) control.minLength = element.minLength;
        if (element.maxLength !== null) control.maxLength = element.maxLength;
        control.value = typeof value === 'string' ? value : '';
      } else {
        control = document.createElement('input');
        if (element.type === 'Number') {
          // A number input sends "" for what the browser can't parse (e.g. "1,5" in English):
          // a text input sends what was typed, and EXT:form's Number validator judges it.
          control.inputMode = 'decimal';
          if (element.placeholder !== null) control.placeholder = element.placeholder;
        } else if (element.type === 'Date') {
          // The browser's date input sends YYYY-MM-DD, the value of a Date field.
          control.type = 'date';
          if (element.minimum !== null) control.min = element.minimum;
          if (element.maximum !== null) control.max = element.maximum;
          if (element.step !== null) control.step = element.step;
        } else if (element.type === 'DatePicker') {
          // Typed in the field's format, which the placeholder shows; the server rejects any other.
          control.placeholder = element.placeholder;
        } else {
          control.type = { Email: 'email', Telephone: 'tel', Url: 'url', Text: 'text', Password: 'password', AdvancedPassword: 'password' }[element.type];
          if (element.placeholder !== null) control.placeholder = element.placeholder;
          if (element.minLength !== null) control.minLength = element.minLength;
          if (element.maxLength !== null) control.maxLength = element.maxLength;
        }
        // A password is never answered: its inputs start empty.
        control.value = typeof value === 'string' && control.type !== 'password' ? value : '';
      }
      control.id = id;
      control.name = element.id;
      control.required = element.required;
      wrapper.append(control);
      controls.push(control);
      if (element.type === 'AdvancedPassword') {
        const confirmation = document.createElement('input');
        confirmation.type = 'password';
        confirmation.autocomplete = 'new-password';
        confirmation.id = `${id}-confirmation`;
        confirmation.required = element.required;
        if (control instanceof HTMLInputElement) control.autocomplete = 'new-password';
        wrapper.append(label(confirmation.id, (element.confirmationLabel ?? this.texts.confirmation) + (element.required ? ' *' : '')), confirmation);
        controls.push(confirmation);
        this.confirmations.set(element, confirmation);
      }
    }
    wrapper.classList.add('field');

    // Every input of the field refers to its description and errors.
    const describedBy: string[] = [];
    if (element.description !== null) {
      const description = this.paragraph(element.description, 'description');
      description.id = `${id}-description`;
      describedBy.push(description.id);
      wrapper.append(description);
    }
    if (errors.length > 0) {
      const error = this.paragraph(errors.map((fieldError) => fieldError.message).join(' '), 'error');
      error.id = `${id}-error`;
      describedBy.push(error.id);
      wrapper.append(error);
    }
    for (const control of controls) {
      if (errors.length > 0) {
        control.setAttribute('aria-invalid', 'true');
      }
      if (describedBy.length > 0) {
        control.setAttribute('aria-describedby', describedBy.join(' '));
      }
    }

    return wrapper;
  }

  // The values to review on a summary page: description lists, those of a section inside its own group.
  private summary(entries: HeadlessFormsSummaryEntry[]): HTMLElement {
    const summary = document.createElement('div');
    summary.className = 'summary';
    const groups = new Map<string, HTMLElement>();
    for (const entry of entries) {
      const parent = (entry.section === null ? undefined : groups.get(entry.section)) ?? summary;
      if (entry.kind === 'section') {
        const group = document.createElement('section');
        const heading = document.createElement('h4');
        heading.textContent = entry.label;
        group.append(heading);
        parent.append(group);
        groups.set(entry.id, group);
        continue;
      }
      let list = parent.lastElementChild;
      if (!(list instanceof HTMLDListElement)) {
        list = document.createElement('dl');
        parent.append(list);
      }
      const term = document.createElement('dt');
      term.textContent = entry.label;
      const description = document.createElement('dd');
      if (Array.isArray(entry.value)) {
        const items = document.createElement('ul');
        for (const value of entry.value) {
          const item = document.createElement('li');
          item.textContent = value;
          items.append(item);
        }
        description.append(items);
      } else {
        description.textContent = entry.value ?? '–';
      }
      list.append(term, description);
    }

    return summary;
  }

  // The messages of the confirmation, the content elements it shows, the
  // flash messages and the case reference of the forms fixture's CRM
  // finisher; the generic thanks without message or content.
  private complete(completion: HeadlessFormsCompleted['completion']): void {
    // What this renderer shows nothing of (an image without header) is no confirmation.
    const contents = completion.content.map(contentElement).filter((element) => element.hasChildNodes());
    const results = completion.results.flatMap((result) => {
      if (result.finisher === 'FlashMessage') {
        return [this.flashMessage(result.result)];
      }
      if (result.finisher === 'AcmeCrm' && result.result !== undefined) {
        return [this.paragraph(`${result.finisher}: ${result.result.reference}`, 'reference')];
      }
      return [];
    });
    if (completion.message.length > 0 || contents.length === 0) {
      const message = document.createElement('div');
      message.className = 'completed';
      message.setAttribute('role', 'status');
      message.tabIndex = -1;
      message.append(...(completion.message.length > 0 ? portableText(completion.message) : [this.paragraph(this.texts.completed, 'text')]));
      this.replaceChildren(message, ...contents, ...results);
      message.focus();
      return;
    }
    contents[0].tabIndex = -1;
    contents[0].setAttribute('role', 'status');
    this.replaceChildren(...contents, ...results);
    contents[0].focus();
  }

  // A flash message like the frontend shows it: its title as a heading.
  private flashMessage(flashMessage: HeadlessFormsFlashMessageFinisherResult['result']): HTMLElement {
    const element = document.createElement('div');
    element.className = `flash-message ${flashMessage.severity}`;
    if (flashMessage.title !== null) {
      const title = document.createElement('h4');
      title.textContent = flashMessage.title;
      element.append(title);
    }
    element.append(this.paragraph(flashMessage.message, 'text'));

    return element;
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
