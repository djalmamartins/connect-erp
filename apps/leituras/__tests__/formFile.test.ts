import { appendFile, filePart } from '../src/api/formFile';

jest.mock('expo-file-system', () => ({
  File: class {
    async arrayBuffer() {
      return new Uint8Array([1, 2, 3]).buffer;
    }
  },
}));

describe('foto no envio multipart (ADR 0704)', () => {
  it('manda nome, tipo e bytes(), que o fetch do Expo SDK 58 aceita', async () => {
    const part = filePart({ uri: 'file:///cache/foto.jpg', name: 'foto-1.jpg', type: 'image/jpeg' });
    expect(part.name).toBe('foto-1.jpg');
    expect(part.type).toBe('image/jpeg');
    expect('uri' in part).toBe(false);
    expect(Array.from(await part.bytes())).toEqual([1, 2, 3]);
  });

  it('põe a parte no FormData sem o objeto {uri} do React Native', async () => {
    const appended: [string, { bytes?: unknown; uri?: unknown }][] = [];
    const form = { append: (name: string, value: never) => appended.push([name, value]) } as unknown as FormData;
    await appendFile(form, 'photo', { uri: 'file:///cache/foto.jpg', name: 'foto-1.jpg', type: 'image/jpeg' });
    expect(appended[0]![0]).toBe('photo');
    expect(typeof appended[0]![1].bytes).toBe('function');
    expect(appended[0]![1].uri).toBeUndefined();
  });
});
