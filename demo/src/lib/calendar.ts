import { ApiError, createApiClient, hydraItems } from '@xima-media/tca-api-client';
import type { components, paths } from '../api/calendar';
import { fetchWithRetries, sessionCookie, typo3Origin, type Visitor } from './api';

// The fixture site "calendar" (`/calendar/`): the own resource calendar_events
// and the event plugins of the headless_calendar fixture, typed by the site's
// own OpenAPI document. Its pages are the demo's paths below /calendar.
export const calendarBase = '/calendar';
const calendar = createApiClient<paths>({ baseUrl: typo3Origin + calendarBase });

type Schemas = components['schemas'];
export type CalendarEvent = Schemas['CalendarEventRead'];
export type CalendarContent = Schemas['HeadlessPagesRead']['regions'][string][number];
export type CalendarPlugins = NonNullable<Schemas['HeadlessPagesLookup']['plugins']>;

/** A content element of a calendar page with the records it shows. */
export type CalendarBlock =
  | { content: CalendarContent; events: CalendarEvent[] }
  | { content: CalendarContent; event: CalendarEvent };

export interface CalendarPage {
  // The title of the path: on an event detail URL the event's, from the fixture's page title provider.
  title: string;
  page: Schemas['HeadlessPagesRead'];
  blocks: CalendarBlock[];
}

// Only a visitor with a TYPO3 session sends its cookie.
function options(visitor: Visitor) {
  return {
    headers: visitor.session === undefined ? {} : { Cookie: `${sessionCookie}=${visitor.session}` },
    fetch: fetchWithRetries,
  };
}

// The page at the path with the records its plugins show, as the visitor may
// see them; null if there is no page or the record of a detail URL is not
// visible to the visitor. The path lookup sends the route arguments of the
// plugins; the event list reads its page of results from them and its page
// size from its mapped FlexForm, the event detail fetches the event of the
// route from the resource, which decides whether the visitor may see it.
export async function loadCalendarPage(path: string, visitor: Visitor): Promise<CalendarPage | null> {
  const lookup = await calendar.GET('/_api/headless_pages', { ...options(visitor), params: { query: { path } } });
  const found = hydraItems(lookup.data)[0];
  if (found === undefined) {
    return null;
  }
  const shown = await calendar.GET('/_api/headless_pages/{uid}', { ...options(visitor), params: { path: { uid: found.uid } } });
  if (shown.data === undefined) {
    throw new Error(`No calendar page ${found.uid}`);
  }
  const plugins = found.plugins ?? {};
  const blocks: CalendarBlock[] = [];
  for (const content of Object.values(shown.data.regions).flat()) {
    const block = await withRecords(content, plugins, visitor);
    if (block === null) {
      return null;
    }
    blocks.push(block);
  }

  return { title: found.title.document, page: shown.data, blocks };
}

async function withRecords(content: CalendarContent, plugins: CalendarPlugins, visitor: Visitor): Promise<CalendarBlock | null> {
  switch (content.CType) {
    case 'calendar_events':
      return { content, events: content.tx_headlesscalendar_events ?? [] };
    case 'headlesscalendar_events': {
      const query = { itemsPerPage: content.pi_flexform?.itemsPerPage ?? undefined, page: plugins.headlesscalendar_events?.currentPage };
      const { data } = await calendar.GET('/_api/calendar_events', { ...options(visitor), params: { query } });

      return { content, events: hydraItems(data) };
    }
    case 'headlesscalendar_eventdetail': {
      const reference = plugins.headlesscalendar_eventdetail?.event;
      const event = reference === undefined ? undefined : await calendarEvent(reference.uid, visitor);

      return event === undefined ? null : { content, event };
    }
    default:
      return { content, events: [] };
  }
}

async function calendarEvent(uid: number, visitor: Visitor): Promise<CalendarEvent | undefined> {
  try {
    return (await calendar.GET('/_api/calendar_events/{uid}', { ...options(visitor), params: { path: { uid } } })).data;
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) {
      return undefined;
    }
    throw error;
  }
}

/** A category with its parents, the way pages and content send them: "Music < Culture". */
export function categoryTrail(category: NonNullable<CalendarEvent['categories']>[number]): string {
  const titles: string[] = [];
  for (let current: unknown = category; typeof current === 'object' && current !== null; current = (current as { parent?: unknown }).parent) {
    titles.push(String((current as { title?: string }).title));
  }

  return titles.join(' < ');
}
