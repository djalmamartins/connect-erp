import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AppState, Platform } from 'react-native';
import { createClient } from '../api/client';
import { leiturasApi, type LeiturasApi, type LoginResult, type Me } from '../api/leituras';
import { apiBaseUrl } from '../config';
import { storage as queueStorage } from '../lib/queue';
import { copies } from '../lib/copies';
import { forgetPush, registerPush } from '../lib/push';
import { askBiometric, biometricInfo, type BiometricInfo } from './biometrics';
import { storage } from './storage';
import { dialog } from '../ui/Dialog';

/** Voltando de mais de 5 minutos em segundo plano, pede a biometria de novo. */
const RELOCK_MS = 5 * 60 * 1000;

type Status = 'loading' | 'signedOut' | 'locked' | 'signedIn';

type AuthValue = {
  status: Status;
  me: Me | null;
  api: LeiturasApi;
  lastLogin: string | null;
  /** Face ID / digital do aparelho e se a pessoa ligou a trava (ADR 0789, como o Meu Dia, ADR 0667). */
  biometric: BiometricInfo & { enabled: boolean };
  unlock(): Promise<boolean>;
  setBiometric(on: boolean): Promise<boolean>;
  login(login: string, password: string): Promise<LoginResult>;
  verifyTwoFactor(challenge: string, code: string): Promise<void>;
  logout(): Promise<void>;
};

const AuthContext = createContext<AuthValue | null>(null);

/**
 * Sessão do app Leituras: token Bearer da equipe (ADR 0660), o mesmo login do ERP, guardado no cofre do celular (fica
 * conectado até sair ou passar 30 dias sem uso). Com a trava ligada em Conta, pede Face ID / digital ao abrir e ao
 * voltar de mais de 5 minutos fora (ADR 0789, igual ao Meu Dia); a biometria só destrava o token, a senha nunca fica.
 */
export function AuthProvider({ children }: { children: ReactNode }) {
  const [status, setStatus] = useState<Status>('loading');
  const [me, setMe] = useState<Me | null>(null);
  const [lastLogin, setLastLogin] = useState<string | null>(null);
  const tokenRef = useRef<string | null>(null);
  const [bio, setBio] = useState<BiometricInfo>({ available: false, label: 'biometria' });
  const [bioEnabled, setBioEnabled] = useState(false);
  const backgroundAt = useRef<number | null>(null);

  const signOutLocally = useCallback(async () => {
    tokenRef.current = null;
    setMe(null);
    setStatus('signedOut');
    await storage.setToken(null);
  }, []);

  const api = useMemo(
    () =>
      leiturasApi(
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

  const start = useCallback(
    async (token: string) => {
      tokenRef.current = token;
      await storage.setToken(token);
      setMe(await api.me());
      setStatus('signedIn');
    },
    [api],
  );

  useEffect(() => {
    let alive = true;
    (async () => {
      const [info, enabled, remembered] = await Promise.all([biometricInfo(), storage.getBiometric(), storage.getLastLogin()]);
      if (!alive) return;
      setBio(info);
      setLastLogin(remembered);
      const locked = enabled && info.available;
      setBioEnabled(locked);
      const token = await storage.getToken();
      if (!token) {
        if (alive) setStatus('signedOut');
        return;
      }
      tokenRef.current = token;
      if (locked) {
        // Os prédios só carregam depois do Face ID / digital.
        if (alive) setStatus('locked');
        return;
      }
      try {
        const data = await api.me();
        if (alive) {
          setMe(data);
          setStatus('signedIn');
        }
      } catch {
        // Sem rede: entra com o token guardado; um 401 já teria limpado a sessão.
        if (alive) setStatus(tokenRef.current ? 'signedIn' : 'signedOut');
      }
    })();
    return () => {
      alive = false;
    };
  }, [api]);

  // Aviso do dia da leitura (ADR 0793): o aparelho entra na lista do push depois de entrar.
  useEffect(() => {
    if (status === 'signedIn') void registerPush(api);
  }, [status, api]);

  useEffect(() => {
    const sub = AppState.addEventListener('change', (next) => {
      if (next === 'background') {
        backgroundAt.current = Date.now();
      } else if (next === 'active' && backgroundAt.current !== null) {
        const away = Date.now() - backgroundAt.current;
        backgroundAt.current = null;
        if (bioEnabled && tokenRef.current && away > RELOCK_MS) {
          setStatus((current) => (current === 'signedIn' ? 'locked' : current));
        }
      }
    });
    return () => sub.remove();
  }, [bioEnabled]);

  const unlock = useCallback(async () => {
    if (!(await askBiometric(bio.label))) return false;
    backgroundAt.current = null;
    try {
      setMe(await api.me());
    } catch {
      // Sem rede: entra com o token guardado; um 401 já teria limpado a sessão.
    }
    if (tokenRef.current) setStatus('signedIn');
    return true;
  }, [api, bio]);

  /** Logo depois de entrar com a senha, oferece uma vez ligar o Face ID / digital (ADR 0789). */
  const offerBiometric = useCallback(async () => {
    if (!bio.available || bioEnabled) return;
    const yes = await dialog.confirm({
      title: `Abrir com ${bio.label}?`,
      message: `Você continua conectado neste celular. Da próxima vez, o app abre com ${bio.label}, sem digitar a senha. Dá para mudar em Conta.`,
      confirm: `Usar ${bio.label}`,
      cancel: 'Agora não',
      tone: 'info',
    });
    if (yes && (await askBiometric(bio.label))) {
      await storage.setBiometric(true);
      setBioEnabled(true);
    }
  }, [bio, bioEnabled]);

  const value = useMemo<AuthValue>(
    () => ({
      status,
      me,
      api,
      lastLogin,
      biometric: { ...bio, enabled: bioEnabled },
      unlock,
      async setBiometric(on) {
        if (on && !(bio.available && (await askBiometric(bio.label)))) return false;
        await storage.setBiometric(on);
        setBioEnabled(on);
        return true;
      },
      async login(login, password) {
        const result = await api.login(login, password, `App Connect Leituras (${Platform.OS})`);
        await storage.setLastLogin(login);
        setLastLogin(login);
        if (result.kind === 'ok') {
          await start(result.session.token);
          void offerBiometric();
        }
        return result;
      },
      async verifyTwoFactor(challenge, code) {
        const session = await api.verifyTwoFactor(challenge, code);
        await start(session.token);
        void offerBiometric();
      },
      async logout() {
        await forgetPush(api);
        try {
          await api.logout();
        } catch {
          // Sem rede: o aparelho esquece o token e o servidor expira a sessão sozinho.
        }
        // Leituras guardadas e fotos ficam só com quem estava conectado.
        queueStorage.clear();
        copies.clear();
        await signOutLocally();
      },
    }),
    [status, me, api, lastLogin, bio, bioEnabled, unlock, offerBiometric, start, signOutLocally],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthValue {
  const value = useContext(AuthContext);
  if (!value) throw new Error('useAuth fora do AuthProvider');
  return value;
}
