// Helpers of the browser checks: the fault proxy every browser request to
// TYPO3 passes (tests/fault-proxy.ts), and the effects of the contact form
// (tt_content 1600) in the DDEV site: its record and its mail.
import { execFileSync } from 'node:child_process';
import { expect } from '@playwright/test';

export const proxy = 'http://localhost:4380';

type Fault = 'request' | 'response';

export interface Forwarded {
  method: string;
  path: string;
  origin: string | null;
  body: string;
  status: number;
  answer: string;
}

/** Fails the next form submissions in order; forgets what TYPO3 got so far. */
export async function arm(...faults: Fault[]): Promise<void> {
  expect((await fetch(`${proxy}/__faults`, { method: 'PUT', body: JSON.stringify(faults) })).status).toBe(204);
}

/** The requests TYPO3 got since the last arm(). */
export async function forwarded(): Promise<Forwarded[]> {
  return ((await (await fetch(`${proxy}/__faults`)).json()) as { forwarded: Forwarded[] }).forwarded;
}

/** The form submissions TYPO3 got since the last arm(), as their intent or action. */
export async function submissions(): Promise<string[]> {
  return (await forwarded())
    .filter((request) => request.method === 'POST')
    .map((request) => {
      const body = JSON.parse(request.body) as { intent?: string; action?: string };
      return body.intent ?? body.action ?? '';
    });
}

function ddev(...command: string[]): string {
  return execFileSync('ddev', command, { encoding: 'utf8' }).trim();
}

/** A name no other run uses, so the effects of one test can be counted. */
export function uniqueName(): string {
  return `Jane ${crypto.randomUUID().slice(0, 8)}`;
}

/** The records and mails the contact form made for the name. */
export async function effects(name: string): Promise<{ records: number; mails: number }> {
  const records = Number(ddev('mysql', '-N', '-e', `SELECT COUNT(*) FROM tx_formsfixture_submission WHERE name = '${name}'`));
  // Mailpit gets the mail from sendmail; give it a moment to index it.
  await new Promise((resolve) => setTimeout(resolve, 500));
  const query = encodeURIComponent(`subject:"Contact request from ${name}"`);
  const mails = (JSON.parse(ddev('exec', 'curl', '-s', `http://127.0.0.1:8025/api/v1/search?query=${query}`)) as { messages_count: number }).messages_count;

  return { records, mails };
}
