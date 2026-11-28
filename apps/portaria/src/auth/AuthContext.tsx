import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { ApiError, createClient } from '../api/client';
import { portariaApi, type Device, type PortariaApi, type Shift, type Staff } from '../api/portaria';
import { apiBaseUrl } from '../config';
import { storage } from './storage';

/**
 * Três estados do tablet da portaria (ADR 0696):
 * - needsDevice: tablet ainda não ativado (ou desligado no ERP) → tela do código.
 * - needsShift: tablet ativado, ninguém no turno → "Quem está no turno?" + PIN.
 * - onShift: porteiro no turno → abas.
 * O token do turno vai nos pedidos quando existe; sem ele, vai o do aparelho.
 */
type Status = 'loading' | 'needsDevice' | 'needsShift' | 'onShift';

type AuthValue = {
  status: Status;
  device: Device | null;
  staff: Staff[];
  shift: Shift | null;
  api: PortariaApi;
  activate(code: string): Promise<void>;
  refreshStaff(): Promise<void>;
  startShift(staffId: number, pin: string): Promise<void>;
  endShift(): Promise<void>;
};

const AuthContext = createContext<AuthValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [status, setStatus] = useState<Status>('loading');
  const [device, setDevice] = useState<Device | null>(null);
  const [staff, setStaff] = useState<Staff[]>([]);
  const [shift, setShift] = useState<Shift | null>(null);
  const deviceRef = useRef<string | null>(null);
  const shiftRef = useRef<string | null>(null);

  const forgetShift = useCallback(async () => {
    shiftRef.current = null;
    setShift(null);
    await storage.setShift(null);
  }, []);

  const forgetDevice = useCallback(async () => {
    await forgetShift();
    deviceRef.current = null;
    setDevice(null);
    setStaff([]);
    await storage.setDevice(null);
    setStatus('needsDevice');
  }, [forgetShift]);

  const api = useMemo(
    () =>
      portariaApi(
        createClient({
          baseUrl: apiBaseUrl(),
          getToken: () => shiftRef.current ?? deviceRef.current,
          onUnauthenticated: () => {
            // O 401 chega antes do erro; quem decide o que esquecer é handle401 (abaixo), pelo código.
          },
        }),
      ),
    [],
  );

  const loadDevice = useCallback(async () => {
    const saved = shiftRef.current;
    shiftRef.current = null;
    try {
      const data = await api.device();
      setDevice(data.device);
      setStaff(data.staff);
    } finally {
      shiftRef.current = saved;
    }
    if (!saved) setStatus('needsShift');
  }, [api]);

  /** Turno vencido → volta ao PIN; aparelho desligado no ERP → volta ao código. */
  const handle401 = useCallback(
    async (error: unknown): Promise<boolean> => {
      if (!(error instanceof ApiError) || error.status !== 401) return false;
      if (error.code === 'shift_ended' || error.code === 'shift_required') {
        await forgetShift();
        await loadDevice();
        return true;
      }
      await forgetDevice();
      return true;
    },
    [forgetShift, forgetDevice, loadDevice],
  );

  useEffect(() => {
    let alive = true;
    (async () => {
      deviceRef.current = await storage.getDevice();
      shiftRef.current = await storage.getShift();
      if (!deviceRef.current) {
        if (alive) setStatus('needsDevice');
        return;
      }
      try {
        if (shiftRef.current) {
          const me = await api.me();
          if (!alive) return;
          setShift(me);
          setDevice(me.device);
          setStatus('onShift');
          return;
        }
        await loadDevice();
      } catch (error) {
        if (await handle401(error)) return;
        // Sem rede: abre com o que está guardado; o primeiro pedido que der 401 corrige.
        if (alive) setStatus(shiftRef.current ? 'onShift' : 'needsShift');
      }
    })();
    return () => {
      alive = false;
    };
  }, [api, loadDevice, handle401]);

  const value = useMemo<AuthValue>(
    () => ({
      status,
      device,
      staff,
      shift,
      api,
      async activate(code) {
        const result = await api.activate(code);
        deviceRef.current = result.device_token;
        await storage.setDevice(result.device_token);
        setDevice(result.device);
        await loadDevice();
      },
      async refreshStaff() {
        try {
          await loadDevice();
        } catch (error) {
          if (!(await handle401(error))) throw error;
        }
      },
      async startShift(staffId, pin) {
        const result = await api.startShift(staffId, pin);
        shiftRef.current = result.shift_token;
        await storage.setShift(result.shift_token);
        const me = await api.me();
        setShift(me);
        setDevice(me.device);
        setStatus('onShift');
      },
      async endShift() {
        try {
          await api.endShift();
        } catch {
          // Sem rede: o aparelho esquece o turno e o servidor o encerra sozinho no prazo.
        }
        await forgetShift();
        try {
          await loadDevice();
        } catch (error) {
          if (!(await handle401(error))) setStatus('needsShift');
        }
      },
    }),
    [status, device, staff, shift, api, loadDevice, handle401, forgetShift],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthValue {
  const value = useContext(AuthContext);
  if (!value) throw new Error('useAuth fora do AuthProvider');
  return value;
}

/**
 * Para as telas: chama a API e, se o turno venceu no meio, volta ao PIN sozinho.
 * Uso: const run = useGuard(); await run(() => api.enter(...)).
 */
export function useGuard() {
  const { endShift } = useAuth();
  return useCallback(
    async <T,>(action: () => Promise<T>): Promise<T> => {
      try {
        return await action();
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) {
          await endShift();
        }
        throw error;
      }
    },
    [endShift],
  );
}
