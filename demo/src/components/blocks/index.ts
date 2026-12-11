import type { HeadlessContentFallbackRead, HeadlessContentRead } from '../../api/schema';
import Bullets from './Bullets.astro';
import Fallback from './Fallback.astro';
import Form from './Form.astro';
import Header from './Header.astro';
import Html from './Html.astro';
import Image from './Image.astro';
import Menu from './Menu.astro';
import Shortcut from './Shortcut.astro';
import Table from './Table.astro';
import Text from './Text.astro';
import Uploads from './Uploads.astro';

export type Content = HeadlessContentRead | HeadlessContentFallbackRead;
type Props<T extends Content['CType']> = { content: Extract<Content, { CType: T }> };

// One component per content type. A type the API adds without a component here
// fails `astro check`, so the demo can't silently drop it.
export const blocks: { [T in Content['CType']]: (props: Props<T>) => unknown } = {
  text: Text,
  textmedia: Text,
  textpic: Text,
  image: Image,
  header: Header,
  bullets: Bullets,
  table: Table,
  uploads: Uploads,
  html: Html,
  shortcut: Shortcut,
  menu_abstract: Menu,
  menu_categorized_content: Menu,
  menu_categorized_pages: Menu,
  menu_pages: Menu,
  menu_recently_updated: Menu,
  menu_related_pages: Menu,
  menu_section: Menu,
  menu_section_pages: Menu,
  menu_sitemap: Menu,
  menu_sitemap_pages: Menu,
  menu_subpages: Menu,
  div: Fallback,
  form_formframework: Form,
};
