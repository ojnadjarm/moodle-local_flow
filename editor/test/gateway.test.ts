import { describe, expect, it } from 'vitest';
import { AjaxGateway } from '../src/gateway/ajax';
import { FakeGateway } from '../src/gateway/fake';
import { GatewayError } from '../src/gateway/gateway';
import { courseFlow } from './fixtures';

const reply = (body: unknown, status = 200): Promise<Response> =>
  Promise.resolve(new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } }));

describe('AjaxGateway', () => {
  it('posts the method with the sesskey and parses the flow JSON', async () => {
    const seen: { url: string; body: string }[] = [];
    const gateway = new AjaxGateway({ wwwroot: 'https://m.test', sesskey: 'k1' }, (url, init) => {
      seen.push({ url, body: String(init.body) });
      return reply([{ error: false, data: { json: JSON.stringify({ flow: { name: 'Course flow', steps: [] }, history: [], canundo: false, readonly: false }) } }]);
    });
    const loaded = await gateway.load('course', 7);
    expect(loaded.flow.name).toBe('Course flow');
    expect(seen[0]?.url).toBe('https://m.test/lib/ajax/service.php?sesskey=k1&info=local_flow_get_flow');
    expect(JSON.parse(seen[0]?.body ?? '[]')).toEqual([{ index: 0, methodname: 'local_flow_get_flow', args: { scope: 'course', id: 7, contextid: 0 } }]);
  });

  it('sends the wanted flow under the parameter names Moodle declares', async () => {
    const args: Record<string, unknown>[] = [];
    const gateway = new AjaxGateway({ wwwroot: '', sesskey: '' }, (_url, init) => {
      args.push((JSON.parse(String(init.body)) as { args: Record<string, unknown> }[])[0]?.args ?? {});
      return reply([{ error: false, data: { writes: [], id: 3, revisionid: 0, applied: [], skipped: [] } }]);
    });
    const flow = courseFlow().flow;
    await gateway.preview('course', 7, flow);
    await gateway.apply('course', 7, flow);
    await gateway.savePath(0, 5, flow);
    expect(args.map((a) => Object.keys(a).sort())).toEqual([['contextid', 'flow', 'id', 'scope'], ['contextid', 'flow', 'id', 'scope'],
      ['contextid', 'id', 'json']]);
  });

  it('opens a new path by its context and stores it only on apply', async () => {
    const gateway = new FakeGateway();
    const loaded = await gateway.load('path', 0, 12);
    expect(loaded.flow).toMatchObject({ id: 0, contextid: 12 });
    await gateway.preview('path', 0, { ...loaded.flow, name: 'Starters' });
    expect(gateway.paths).toBe(0);
    const result = await gateway.apply('path', 0, { ...loaded.flow, name: 'Starters' });
    expect(gateway.paths).toBe(1);
    expect((await gateway.load('path', result.id ?? 0)).flow.name).toBe('Starters');
  });

  it('turns a Moodle exception into a readable error', async () => {
    const gateway = new AjaxGateway({ wwwroot: '', sesskey: '' }, () =>
      reply([{ error: true, exception: { message: 'No permission', errorcode: 'nopermissions' } }]));
    await expect(gateway.undo('course', 1)).rejects.toEqual(new GatewayError('No permission', 'nopermissions'));
  });
});
