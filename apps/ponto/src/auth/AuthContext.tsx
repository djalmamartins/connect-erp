import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Platform } from 'react-native';
import { createClient } from '../api/client';
import { pontoApi, type Me, type PontoApi } from '../api/ponto';
import { apiBaseUrl } from '../config';
import { storage as queueStorage } from '../lib/queue';
import { storage } from './storage';

type Status = 'loading' | 'signedOut' | 'signedIn';

type AuthValue = {
  status: Status;
  me: Me | null;
  api: PontoApi;
  activate(cpf: string, code: string): Promise<void>;
  refresh(): Promise<Me | null>;
  logout(): Promise<void>;
};

const AuthContext = createContext<AuthValue | null>(null);

/**
 * Celular ativado para o ponto (ADR 0697): CPF + código de 6 números do gestor viram um token guardado no cofre do
 * aparelho. Celular desligado no ERP (ou ativado em outro aparelho) recebe 401 e volta para a tela de ativar.
 */
export function AuthProvider({ children }: { children: ReactNode }) {
  const [status, setStatus] = useState<Status>('loading');
  const [me, setMe] = useState<Me | null>(null);
  const tokenRef = useRef<string | null>(null);

  const signOutLocally = useCallback(async () => {
    tokenRef.current = null;
    setMe(null);
    setStatus('signedOut');
    queueStorage.clear();
    await storage.setToken(null);
  }, []);

  const api = useMemo(
    () =>
      pontoApi(
        createClient({
          baseUrl: apiBaseUrl(),
          getToken: () => tokenRef.current,
          onUnauthenticated: () => {
            if (tokenRef.current !== null) void signOutLocally();
          },
        }),
      ),
    [signOutLocally],
  );

  useEffect(() => {
    let alive = true;
    (async () => {
      const token = await storage.getToken();
      if (!token) {
        if (alive) setStatus('signedOut');
        return;
      }
      tokenRef.current = token;
      try {
        const data = await api.me();
        if (alive) {
          setMe(data);
          setStatus('signedIn');
        }
      } catch {
        // Sem internet: entra com o token guardado e bate o ponto na fila; um 401 já teria limpado.
        if (alive) setStatus(tokenRef.current ? 'signedIn' : 'signedOut');
      }
    })();
    return () => {
      alive = false;
    };
  }, [api]);

  const refresh = useCallback(async () => {
    try {
      const data = await api.me();
      setMe(data);
      return data;
    } catch {
      return null;
    }
  }, [api]);

  const value = useMemo<AuthValue>(
    () => ({
      status,
      me,
      api,
      refresh,
      async activate(cpf, code) {
        const result = await api.activate(cpf, code, `Connect Ponto (${Platform.OS === 'ios' ? 'iPhone' : Platform.OS === 'android' ? 'Android' : Platform.OS})`);
        tokenRef.current = result.token;
        await storage.setToken(result.token);
        setMe(await api.me());
        setStatus('signedIn');
      },
      async logout() {
        try {
          await api.logout();
        } catch {
          // Sem internet: o celular esquece o token; o gestor pode desligar no ERP.
        }
        await signOutLocally();
      },
    }),
    [status, me, api, refresh, signOutLocally],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthValue {
  const value = useContext(AuthContext);
  if (!value) throw new Error('useAuth fora do AuthProvider');
  return value;
}
