// The search dialog's behaviour, loaded only when the dialog first opens.
// Pagefind picks the index of the page's <html lang>; the site filter keeps
// product and specimen results apart.

type Result = { url: string; excerpt: string; meta: { title?: string } };
type Search = { results: { data(): Promise<Result> }[] };
type Pagefind = {
  options(options: { baseUrl: string }): Promise<void>;
  debouncedSearch(term: string, options: { filters: Record<string, string> }, timeout?: number): Promise<Search | null>;
};

const shown = 8;

export async function attach(dialog: HTMLDialogElement): Promise<void> {
  const { index, base, site, one, many, none } = dialog.dataset as Record<string, string>;
  const form = dialog.querySelector<HTMLFormElement>('form[role="search"]')!;
  const input = form.querySelector<HTMLInputElement>('input')!;
  const status = dialog.querySelector<HTMLElement>('[role="status"]')!;
  const list = dialog.querySelector<HTMLOListElement>('.search-results')!;
  const pagefind = (await import(index)) as Pagefind;
  await pagefind.options({ baseUrl: base });

  const run = async () => {
    const term = input.value.trim();
    if (!term) {
      list.replaceChildren();
      status.textContent = '';
      return;
    }
    const search = await pagefind.debouncedSearch(term, { filters: { site } }, 150);
    if (!search) return;
    const results = await Promise.all(search.results.slice(0, shown).map((result) => result.data()));
    // The visitor typed on while this search ran.
    if (term !== input.value.trim()) return;
    list.replaceChildren(...results.map(item));
    const count = search.results.length;
    status.textContent = count === 0 ? none : count === 1 ? one : many.replace('{n}', String(count));
  };

  input.addEventListener('input', run);
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    list.querySelector('a')?.click();
  });
  // A click on the backdrop lands on the dialog element itself.
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) dialog.close();
  });
  await run();
}

function item(result: Result): HTMLLIElement {
  const li = document.createElement('li');
  const link = document.createElement('a');
  const excerpt = document.createElement('p');
  link.href = result.url;
  link.textContent = result.meta.title ?? result.url;
  // Pagefind escapes the indexed text and only adds <mark> around matches.
  excerpt.innerHTML = result.excerpt;
  li.append(link, excerpt);
  return li;
}
