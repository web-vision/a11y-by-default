import { IssueProviderClient } from '../../src/scan/IssueProviderClient';
import type { AccessibilityIssue } from '../../src/types';

function makeIssue(id: string): AccessibilityIssue {
  return { id, impact: 'serious', description: 'd', help: 'h', helpUrl: '', tags: [], nodes: [] };
}

const validNode = { html: '<p>', target: ['p'] };

function withNode(node: Record<string, unknown>): Record<string, unknown> {
  return { ...makeIssue('a'), nodes: [node] };
}

function jsonResponse(body: unknown, status = 200): Response {
  return {
    ok: status >= 200 && status < 300,
    status,
    json: async () => body,
  } as unknown as Response;
}

describe('IssueProviderClient', () => {
  let fetchMock: jest.Mock;

  beforeEach(() => {
    fetchMock = jest.fn();
    (global as unknown as Record<string, unknown>).fetch = fetchMock;
  });

  afterEach(() => {
    jest.useRealTimers();
  });

  it('does not call fetch without providers', async () => {
    await expect(new IssueProviderClient().fetchAll({})).resolves.toEqual({ issues: [], failed: [] });
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('keeps the issues of working providers and reports a failing provider', async () => {
    fetchMock.mockImplementation(async (url: string) =>
      url === '/first' ? jsonResponse([makeIssue('a'), makeIssue('b')]) : jsonResponse({}, 403),
    );

    const result = await new IssueProviderClient().fetchAll({ first: '/first', second: '/second' });

    expect(result.issues.map((i) => i.id)).toEqual(['a', 'b']);
    expect(result.failed).toEqual(['second']);
  });

  it('accepts a fully valid entry with optional node fields', async () => {
    const issue = {
      ...makeIssue('a'),
      helpUrl: 'https://example.com/help',
      tags: ['wcag2a'],
      nodes: [
        { ...validNode, contentElementUid: 3, dataAvailable: true, record: { table: 'tt_content', uid: 3 } },
        validNode,
      ],
    };
    fetchMock.mockResolvedValue(jsonResponse([issue]));

    const result = await new IssueProviderClient().fetchAll({ first: '/first' });

    expect(result).toEqual({ issues: [issue], failed: [] });
  });

  it('sends same-origin credentials and the JSON accept header', async () => {
    fetchMock.mockResolvedValue(jsonResponse([]));

    await new IssueProviderClient().fetchAll({ first: '/first' });

    const init = fetchMock.mock.calls[0][1] as RequestInit;
    expect(init.credentials).toBe('same-origin');
    expect(init.headers).toEqual({ Accept: 'application/json' });
  });

  it.each<[string, () => Response]>([
    [
      'invalid JSON',
      () =>
        ({
          ok: true,
          status: 200,
          json: async () => {
            throw new SyntaxError('bad');
          },
        }) as unknown as Response,
    ],
    ['a non-array body', () => jsonResponse({ id: 'a', nodes: [] })],
    ['an entry without nodes', () => jsonResponse([{ ...makeIssue('a'), nodes: undefined }])],
    ['an entry without a string id', () => jsonResponse([{ ...makeIssue('a'), id: 5 }])],
    ['an entry without helpUrl', () => jsonResponse([{ ...makeIssue('a'), helpUrl: undefined }])],
    ['an unknown impact', () => jsonResponse([{ ...makeIssue('a'), impact: 'blocker' }])],
    ['a javascript: helpUrl', () => jsonResponse([{ ...makeIssue('a'), helpUrl: 'javascript:alert(1)' }])],
    ['non-string tags', () => jsonResponse([{ ...makeIssue('a'), tags: [1] }])],
    ['a node without html', () => jsonResponse([withNode({ target: ['p'] })])],
    ['a node target that is not an array', () => jsonResponse([withNode({ html: '<p>', target: 'p' })])],
    ['a non-numeric contentElementUid', () => jsonResponse([withNode({ ...validNode, contentElementUid: '1' })])],
    ['a non-boolean dataAvailable', () => jsonResponse([withNode({ ...validNode, dataAvailable: 1 })])],
    [
      'a record with a bad table name',
      () => jsonResponse([withNode({ ...validNode, record: { table: 'tt-content', uid: 1 } })]),
    ],
    [
      'a record with a zero uid',
      () => jsonResponse([withNode({ ...validNode, record: { table: 'tt_content', uid: 0 } })]),
    ],
    [
      'a record with a non-integer uid',
      () => jsonResponse([withNode({ ...validNode, record: { table: 'tt_content', uid: '5' } })]),
    ],
    ['one invalid entry among valid ones', () => jsonResponse([makeIssue('a'), { ...makeIssue('b'), impact: 'x' }])],
    ['a non-object entry', () => jsonResponse(['x'])],
  ])('counts %s as failed', async (_label, response) => {
    fetchMock.mockResolvedValue(response());

    const result = await new IssueProviderClient().fetchAll({ first: '/first' });

    expect(result).toEqual({ issues: [], failed: ['first'] });
  });

  it('counts a network error as failed', async () => {
    fetchMock.mockRejectedValue(new TypeError('network'));

    const result = await new IssueProviderClient().fetchAll({ first: '/first' });

    expect(result).toEqual({ issues: [], failed: ['first'] });
  });

  it('counts a timeout as failed and aborts the request', async () => {
    jest.useFakeTimers();
    let signal: AbortSignal | undefined;
    fetchMock.mockImplementation(
      (_url: string, init: RequestInit) =>
        new Promise((_resolve, reject) => {
          signal = init.signal as AbortSignal;
          signal.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')));
        }),
    );

    const pending = new IssueProviderClient().fetchAll({ first: '/first' }, 50);
    await jest.advanceTimersByTimeAsync(50);

    await expect(pending).resolves.toEqual({ issues: [], failed: ['first'] });
    expect(signal?.aborted).toBe(true);
  });
});
