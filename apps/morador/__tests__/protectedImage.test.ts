const mockDownload = jest.fn();
jest.mock('expo-file-system', () => {
  class File {
    uri: string;
    constructor(dir: { uri: string }, name: string) {
      this.uri = dir.uri + name;
    }
    static downloadFileAsync(...args: unknown[]) {
      return mockDownload(...args);
    }
  }
  return { File, Paths: { cache: { uri: 'file:///cache/' } } };
});

import { cacheFileName, loadProtectedImage, needsDownload } from '../src/lib/protectedImage';

const auth = { Accept: 'application/json', Authorization: 'Bearer abc' };

describe('protectedImage (ADR 0775)', () => {
  beforeEach(() => mockDownload.mockReset());

  it('só baixa antes quando a foto é da internet e leva o login', () => {
    expect(needsDownload({ uri: 'http://192.168.0.10:8090/api/v1/resident/profile/photo?v=1', headers: auth })).toBe(true);
    expect(needsDownload({ uri: 'http://192.168.0.10:8090/storage/images/cache/a.jpg' })).toBe(false);
    expect(needsDownload({ uri: 'file:///cache/foto.jpg', headers: auth })).toBe(false);
    expect(needsDownload(null)).toBe(false);
  });

  it('o mesmo endereço cai no mesmo arquivo, outra versão em outro', () => {
    const a = cacheFileName('http://x/api/v1/resident/profile/photo?v=1');
    expect(a).toMatch(/^foto-[0-9a-f]{16}\.img$/);
    expect(cacheFileName('http://x/api/v1/resident/profile/photo?v=1')).toBe(a);
    expect(cacheFileName('http://x/api/v1/resident/profile/photo?v=2')).not.toBe(a);
  });

  it('baixa com o cabeçalho do login e devolve o arquivo local', async () => {
    mockDownload.mockImplementation(async (_url: string, dest: { uri: string }) => dest);
    const uri = 'http://x/api/v1/inspections/1/photos/9';
    const local = await loadProtectedImage({ uri, headers: auth });
    expect(local).toBe('file:///cache/' + cacheFileName(uri));
    expect(mockDownload).toHaveBeenCalledWith(uri, expect.anything(), { headers: auth, idempotent: true });
    await loadProtectedImage({ uri, headers: auth });
    expect(mockDownload).toHaveBeenCalledTimes(1);
  });

  it('servidor recusou (401): falha agora e tenta de novo na próxima vez', async () => {
    mockDownload.mockRejectedValueOnce(new Error('HTTP 401'));
    const uri = 'http://x/api/v1/resident/profile/photo?v=7';
    await expect(loadProtectedImage({ uri, headers: auth })).rejects.toThrow('401');
    mockDownload.mockImplementation(async (_url: string, dest: { uri: string }) => dest);
    await expect(loadProtectedImage({ uri, headers: auth })).resolves.toContain('file:///cache/');
  });
});
