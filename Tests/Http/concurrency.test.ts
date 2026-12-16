// Ownership of form interactions under real parallel HTTP workers of the
// DDEV site: requests are held at barriers in PHP (the fixture form
// probe-barrier, Tests/Functional/Form/Fixture/Barrier.php) so that they
// overlap exactly where a race can happen, while the database, the mails and
// the clean-up command are the real ones.
//
//   CONCURRENCY_CHECKS  "1" runs them (needs ddev and the site's var/ folder)
//   TYPO3_BASE_URL      as in api.test.ts
//
// Points a submission of run <run> can be held at, once the test armed them:
//   submit  after validation, before the submission claims the interaction
//   first   in the first finisher, before any effect
//   effect  after SaveToDatabase, before the mail
import { afterAll, beforeAll, describe, expect, test } from 'bun:test';
import { existsSync, mkdirSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { assertContract, base, type Json, writeRecords } from './contract';

type Answer = { status: number; body: Json; retryAfter: string | null };

const barriers = `${import.meta.dir}/../../var/barriers`;
const form = 1726;

// Also when skipped, so no bodies of an earlier run stay behind.
afterAll(() => writeRecords('concurrency'));

describe.skipIf(process.env.CONCURRENCY_CHECKS !== '1')('interaction ownership under parallel workers', () => {
  function ddev(...command: string[]): string {
    const result = Bun.spawnSync(['ddev', ...command]);
    expect(result.exitCode, result.stderr.toString()).toBe(0);

    return result.stdout.toString().trim();
  }

  const sql = (statement: string) => ddev('mysql', '-N', '-e', statement);
  const cleanUp = () => ddev('exec', 'vendor/bin/typo3', 'tca-api-headless:forms:clean-up');
  const handle = (state: string) => `handle = '${new Bun.CryptoHasher('sha256').update(state).digest('hex')}'`;
  const rows = (run: string) => Number(sql(`SELECT COUNT(*) FROM tx_formsfixture_submission WHERE name = '${run}'`));

  async function mails(run: string): Promise<number> {
    // Mailpit gets the mail from sendmail; give it a moment to index it.
    await Bun.sleep(500);
    const query = encodeURIComponent(`subject:"Barrier ${run}"`);

    return JSON.parse(ddev('exec', 'curl', '-s', `http://127.0.0.1:8025/api/v1/search?query=${query}`)).messages_count;
  }

  const newRun = () => `run-${crypto.randomUUID().slice(0, 13)}`;
  const arm = (run: string, ...points: string[]) => points.forEach((point) => writeFileSync(`${barriers}/${run}.${point}.armed`, ''));
  const release = (run: string, point: string) => writeFileSync(`${barriers}/${run}.${point}.go`, '');
  const arrived = (run: string, point: string) =>
    readdirSync(barriers).filter((file) => file.startsWith(`${run}.${point}.`) && file.endsWith('.arrived')).length;

  /** Waits until $count requests are held at the point. */
  async function held(run: string, point: string, count: number): Promise<void> {
    const until = Date.now() + 15_000;
    while (arrived(run, point) < count) {
      if (Date.now() > until) {
        throw new Error(`${arrived(run, point)} of ${count} requests reached ${run}.${point}`);
      }
      await Bun.sleep(20);
    }
  }

  async function begin(): Promise<Json> {
    const response = await fetch(`${base}/_api/headless_forms/${form}`);
    expect(response.status).toBe(200);
    const body = await response.json();
    assertContract(response.url, 'get', response.status, response.headers.get('content-type') ?? '', body);

    return body;
  }

  async function answer(response: Response): Promise<Answer> {
    const body = await response.json();
    assertContract(response.url, 'post', response.status, response.headers.get('content-type') ?? '', body);

    return { status: response.status, body, retryAfter: response.headers.get('retry-after') };
  }

  function submit(begun: Json, run: string, requestId: string): Promise<Answer> {
    const values = { run, ...(begun.definition.honeypot === null ? {} : { [begun.definition.honeypot]: '' }) };

    return fetch(`${base}/_api/headless_forms`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ protocolVersion: 1, form, state: begun.state, expectedRevision: begun.revision, action: 'submit', requestId, values }),
    }).then(answer);
  }

  function resume(state: string): Promise<Answer> {
    return fetch(`${base}/_api/headless_forms`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ protocolVersion: 1, form, state, intent: 'resume' }),
    }).then(answer);
  }

  /** Tracks whether a request answered yet. */
  function pending(request: Promise<Answer>): { request: Promise<Answer>; answered: () => boolean } {
    let answered = false;
    request.then(() => (answered = true), () => (answered = true));

    return { request, answered: () => answered };
  }

  /** Waits until all but one of the requests answered; returns the answers and the one still held. */
  async function allButOne(requests: ReturnType<typeof pending>[]): Promise<{ answers: Answer[]; held: Promise<Answer> }> {
    const until = Date.now() + 15_000;
    while (requests.filter((request) => request.answered()).length < requests.length - 1 && Date.now() < until) {
      await Bun.sleep(20);
    }
    const waiting = requests.filter((request) => !request.answered());
    expect(waiting).toHaveLength(1);

    return { answers: await Promise.all(requests.filter((request) => request.answered()).map(({ request }) => request)), held: waiting[0].request };
  }

  beforeAll(() => mkdirSync(barriers, { recursive: true }));
  afterAll(() => {
    if (existsSync(barriers)) {
      rmSync(barriers, { recursive: true });
    }
  });

  test('one of many parallel submissions owns the run, the others learn it is processing', async () => {
    const run = newRun();
    const begun = await begin();
    arm(run, 'submit', 'effect');
    const requestIds = Array.from({ length: 6 }, (_, index) => `${run}-${index}`);
    const submissions = requestIds.map((requestId) => pending(submit(begun, run, requestId)));

    // All six are bound and validated at the same time, none has claimed yet.
    await held(run, 'submit', 6);
    release(run, 'submit');
    await held(run, 'effect', 1);

    // While the owner is held after its first effect, everyone else is told so.
    const { answers, held: ownerRequest } = await allButOne(submissions);
    const owner = answers[0].body.requestId;
    expect(requestIds).toContain(owner);
    for (const { status, body, retryAfter } of [...answers, await resume(begun.state)]) {
      expect([status, body.status, body.requestId, retryAfter]).toEqual([202, 'processing', owner, '2']);
    }
    expect(arrived(run, 'effect')).toBe(1);

    release(run, 'effect');
    const completed = await ownerRequest;
    expect([completed.status, completed.body.status, completed.body.requestId]).toEqual([200, 'completed', owner]);
    expect([rows(run), await mails(run)]).toEqual([1, 1]);

    // Retries and late requests afterwards: the owner's answer again, the others are told the run is over.
    const late = await Promise.all(requestIds.map((requestId) => submit(begun, run, requestId)));
    for (const [index, { status, body }] of late.entries()) {
      expect([requestIds[index], status, body.code ?? body]).toEqual(requestIds[index] === owner ? [owner, 200, completed.body] : [requestIds[index], 409, 'interaction_terminal']);
    }
    expect((await resume(begun.state)).body).toEqual(completed.body);
    expect([rows(run), await mails(run)]).toEqual([1, 1]);
  }, 60_000);

  test('parallel retries of one submission run it once and all get its answer', async () => {
    const run = newRun();
    const begun = await begin();
    arm(run, 'submit', 'effect');
    const retries = Array.from({ length: 4 }, () => pending(submit(begun, run, run)));

    await held(run, 'submit', 4);
    release(run, 'submit');
    await held(run, 'effect', 1);

    const { answers, held: ownerRequest } = await allButOne(retries);
    for (const { status, body } of answers) {
      expect([status, body.status, body.requestId]).toEqual([202, 'processing', run]);
    }

    release(run, 'effect');
    const completed = await ownerRequest;
    expect([completed.status, completed.body.status]).toEqual([200, 'completed']);
    for (const { status, body } of await Promise.all(Array.from({ length: 4 }, () => submit(begun, run, run)))) {
      expect([status, body]).toEqual([200, completed.body]);
    }
    expect([arrived(run, 'effect'), rows(run), await mails(run)]).toEqual([1, 1, 1]);
  }, 60_000);

  for (const [point, outcome, effects] of [['first', 'unknown', 0], ['effect', 'partial', 1]] as const) {
    test(`an owner that lost its lease ${point === 'first' ? 'before' : 'after'} an effect stops, and the clean-up's ${outcome} result stands`, async () => {
      const run = newRun();
      const begun = await begin();
      arm(run, point);
      const owner = pending(submit(begun, run, run));
      await held(run, point, 1);

      // The owner stalls: its lease runs out while it is still at work, and the clean-up ends its run meanwhile.
      sql(`UPDATE tx_tcaapiheadless_form_interaction SET lease_until = UNIX_TIMESTAMP() - 1 WHERE ${handle(begun.state)}`);
      expect(cleanUp()).toMatch(/^[1-9]\d* abandoned submission\(s\) ended/);
      const reaped = await resume(begun.state);
      expect([reaped.status, reaped.body.status, reaped.body.code, reaped.body.outcome, reaped.body.requestId]).toEqual([500, 'failed', 'processing_orphaned', outcome, run]);
      expect(owner.answered()).toBe(false);

      release(run, point);
      const stopped = await owner.request;
      expect([stopped.status, stopped.body]).toEqual([500, reaped.body]);
      expect([rows(run), await mails(run)]).toEqual([effects, 0]);

      // A late request is told the run is over; the clean-up never ends it twice.
      expect((await submit(begun, run, `${run}-late`)).body.code).toBe('interaction_terminal');
      expect((await submit(begun, run, run)).body).toEqual(reaped.body);
      cleanUp();
      expect((await resume(begun.state)).body).toEqual(reaped.body);
      expect([rows(run), await mails(run)]).toEqual([effects, 0]);
    }, 60_000);
  }

  test('the clean-up deletes an expired interaction a submission is about to claim, and it is told so', async () => {
    const run = newRun();
    const begun = await begin();
    arm(run, 'submit');
    const late = submit(begun, run, run);
    await held(run, 'submit', 1);

    sql(`UPDATE tx_tcaapiheadless_form_interaction SET expires = UNIX_TIMESTAMP() - 1 WHERE ${handle(begun.state)}`);
    expect(cleanUp()).toMatch(/, [1-9]\d* expired interaction\(s\) deleted/);
    expect(sql(`SELECT COUNT(*) FROM tx_tcaapiheadless_form_interaction WHERE ${handle(begun.state)}`)).toBe('0');

    release(run, 'submit');
    const { status, body } = await late;
    expect([status, body.code]).toEqual([410, 'interaction_expired']);
    expect([rows(run), await mails(run)]).toEqual([0, 0]);
  }, 60_000);

  test('the clean-up leaves a run in progress alone, even past its expiry', async () => {
    const run = newRun();
    const begun = await begin();
    arm(run, 'effect');
    const owner = submit(begun, run, run);
    await held(run, 'effect', 1);

    sql(`UPDATE tx_tcaapiheadless_form_interaction SET expires = UNIX_TIMESTAMP() - 1 WHERE ${handle(begun.state)}`);
    cleanUp();
    expect(sql(`SELECT status FROM tx_tcaapiheadless_form_interaction WHERE ${handle(begun.state)}`)).toBe('processing');

    release(run, 'effect');
    const { status, body } = await owner;
    expect([status, body.status]).toEqual([200, 'completed']);
    expect([rows(run), await mails(run)]).toEqual([1, 1]);
  }, 60_000);
});
