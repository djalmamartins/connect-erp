import { photoUrl } from '../src/lib/photoUrl';

describe('photoUrl (ADR 0704)', () => {
  const base = 'http://192.168.0.10:8091/';

  it('troca o servidor do laboratório pelo da ponte do celular', () => {
    expect(photoUrl('http://localhost/storage/images/cache/abc-160x160.jpg', base)).toBe('http://192.168.0.10:8091/storage/images/cache/abc-160x160.jpg');
    expect(photoUrl('https://erp.connect.lab/storage/images/cache/abc-160x160.jpg', base)).toBe('http://192.168.0.10:8091/storage/images/cache/abc-160x160.jpg');
    expect(photoUrl('http://127.0.0.1:8088/storage/images/cache/a.png', base)).toBe('http://192.168.0.10:8091/storage/images/cache/a.png');
  });

  it('deixa como está o endereço público de produção', () => {
    expect(photoUrl('https://www.connectcondominios.com.br/storage/images/cache/a.jpg', base)).toBe('https://www.connectcondominios.com.br/storage/images/cache/a.jpg');
  });

  it('completa caminho relativo e devolve null sem foto', () => {
    expect(photoUrl('/storage/images/cache/a.jpg', base)).toBe('http://192.168.0.10:8091/storage/images/cache/a.jpg');
    expect(photoUrl(null, base)).toBeNull();
    expect(photoUrl('  ', base)).toBeNull();
  });
});
