import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { ApiError } from '../api/client';
import type { Building, Meter, Route } from '../api/leituras';
import { useAuth } from '../auth/AuthContext';
import { currentPosition } from './location';
import { afterAttempt, dropOldSkips, EMPTY, isOffline, put, remove, skip as skipIn, storage, unskip, type QueueItem, type QueueState } from './queue';
import { currentCompetence, meterKey, type MeterState } from './reading';

export type SendSummary = { sent: number; flagged: number; failed: number; waiting: number; skipped: number; condominium: string };

type Work = {
  competence: string;
  position: { latitude: number; longitude: number } | null;
  buildings: Building[] | null;
  buildingsError: ApiError | null;
  locating: boolean;
  building: Building | null;
  chooseBuilding(id: number): void;
  refreshBuildings(): Promise<void>;
  route: Route | null;
  routeError: ApiError | null;
  routeLoading: boolean;
  reloadRoute(): Promise<void>;
  queue: QueueState;
  meterState(m: Meter): MeterState;
  pendingFor(condominiumId: number | null): QueueItem[];
  save(item: QueueItem): Promise<'sent' | 'waiting' | 'failed'>;
  sendAll(condominiumId?: number | null): Promise<SendSummary>;
  discard(key: string): void;
  skip(m: Meter, reason: string): void;
  unskip(m: Meter): void;
  markHere(): Promise<boolean>;
};

const WorkContext = createContext<Work | null>(null);

/** Estado do trabalho do dia: prédio escolhido, relógios do mês e a fila de leituras guardadas no celular. */
export function WorkProvider({ children }: { children: ReactNode }) {
  const { api, me } = useAuth();
  const competence = currentCompetence();
  const [position, setPosition] = useState<{ latitude: number; longitude: number } | null>(null);
  const [locating, setLocating] = useState(true);
  const [buildings, setBuildings] = useState<Building[] | null>(null);
  const [buildingsError, setBuildingsError] = useState<ApiError | null>(null);
  const [chosen, setChosen] = useState<number | null>(null);
  const [route, setRoute] = useState<Route | null>(null);
  const [routeError, setRouteError] = useState<ApiError | null>(null);
  const [routeLoading, setRouteLoading] = useState(false);
  const [queue, setQueue] = useState<QueueState>(EMPTY);
  const queueRef = useRef<QueueState>(EMPTY);
  const sending = useRef(false);

  const commit = useCallback((next: QueueState) => {
    queueRef.current = next;
    setQueue(next);
    storage.write(next);
  }, []);

  // Fila guardada no celular; de outra pessoa (outro login neste aparelho) começa do zero.
  useEffect(() => {
    if (!me) return;
    void (async () => {
      const saved = await storage.read();
      const mine = saved.userId === null || saved.userId === me.id ? saved : EMPTY;
      commit(dropOldSkips({ ...mine, userId: me.id }, competence));
    })();
  }, [me, competence, commit]);

  const refreshBuildings = useCallback(async () => {
    setLocating(true);
    const here = await currentPosition();
    setPosition(here ? { latitude: here.latitude, longitude: here.longitude } : null);
    setLocating(false);
    try {
      setBuildings(await api.buildings(here, competence));
      setBuildingsError(null);
    } catch (e) {
      setBuildingsError(e instanceof ApiError ? e : new ApiError(0, 'unknown', 'Não foi possível carregar os prédios.'));
    }
  }, [api, competence]);

  useEffect(() => {
    void refreshBuildings();
  }, [refreshBuildings]);

  const building = useMemo(() => {
    if (!buildings || buildings.length === 0) return null;
    if (chosen !== null) return buildings.find((b) => b.id === chosen) ?? null;
    return buildings.find((b) => b.here) ?? null;
  }, [buildings, chosen]);

  const reloadRoute = useCallback(async () => {
    if (!building) {
      setRoute(null);
      return;
    }
    setRouteLoading(true);
    try {
      setRoute(await api.route(building.id, competence));
      setRouteError(null);
    } catch (e) {
      setRouteError(e instanceof ApiError ? e : new ApiError(0, 'unknown', 'Não foi possível carregar os relógios.'));
    } finally {
      setRouteLoading(false);
    }
  }, [api, building, competence]);

  useEffect(() => {
    void reloadRoute();
  }, [reloadRoute]);

  const meterState = useCallback(
    (m: Meter): MeterState => {
      const key = meterKey(m.meter_id, competence);
      const item = queue.items.find((i) => i.key === key);
      if (item) return item.error ? 'failed' : 'pending';
      if (m.reading) return 'done';
      if (queue.skips.some((s) => s.key === key)) return 'skipped';
      return 'todo';
    },
    [queue, competence],
  );

  const attempt = useCallback(
    async (item: QueueItem): Promise<'sent' | 'waiting' | 'failed'> => {
      try {
        await api.record(item.input, item.photoUri ? { uri: item.photoUri, name: 'leitura.jpg', type: 'image/jpeg' } : null);
        storage.dropPhoto(item.photoUri);
        commit(afterAttempt(queueRef.current, item.key, { ok: true }));
        return 'sent';
      } catch (e) {
        const offline = isOffline(e);
        commit(afterAttempt(queueRef.current, item.key, { ok: false, offline, message: e instanceof ApiError ? e.message : 'Não foi possível enviar.' }));
        return offline ? 'waiting' : 'failed';
      }
    },
    [api, commit],
  );

  const sendAll = useCallback(
    async (condominiumId: number | null = null): Promise<SendSummary> => {
      const items = queueRef.current.items.filter((i) => condominiumId === null || i.condominium.id === condominiumId);
      const summary: SendSummary = { sent: 0, flagged: 0, failed: 0, waiting: 0, skipped: 0, condominium: items[0]?.condominium.name ?? building?.name ?? '' };
      if (sending.current) return { ...summary, waiting: items.length };
      sending.current = true;
      try {
        for (const item of items) {
          const result = await attempt(item);
          if (result === 'sent') {
            summary.sent++;
            if (item.flagged) summary.flagged++;
          } else if (result === 'failed') summary.failed++;
          else summary.waiting++;
        }
      } finally {
        sending.current = false;
      }
      summary.skipped = queueRef.current.skips.filter((s) => condominiumId === null || s.condominiumId === condominiumId).length;
      if (summary.sent > 0) void reloadRoute();
      return summary;
    },
    [attempt, building, reloadRoute],
  );

  // Ao abrir o app (e ao voltar a internet, no próximo envio), manda o que ficou guardado.
  useEffect(() => {
    if (me && queue.userId === me.id && queue.items.some((i) => !i.error) && !sending.current) {
      const timer = setTimeout(() => void sendAll(null), 1500);
      return () => clearTimeout(timer);
    }
    return undefined;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [me, queue.userId]);

  const value = useMemo<Work>(
    () => ({
      competence,
      position,
      buildings,
      buildingsError,
      locating,
      building,
      chooseBuilding: (id) => setChosen(id),
      refreshBuildings,
      route,
      routeError,
      routeLoading,
      reloadRoute,
      queue,
      meterState,
      pendingFor: (id) => queue.items.filter((i) => id === null || i.condominium.id === id),
      async save(item) {
        const kept = item.photoUri ? { ...item, photoUri: storage.keepPhoto(item.photoUri, item.key) } : item;
        const old = queueRef.current.items.find((i) => i.key === item.key);
        if (old && old.photoUri !== kept.photoUri) storage.dropPhoto(old.photoUri);
        commit(put(queueRef.current, kept));
        return attempt(kept);
      },
      sendAll,
      discard(key) {
        const item = queueRef.current.items.find((i) => i.key === key);
        storage.dropPhoto(item?.photoUri ?? null);
        commit(remove(queueRef.current, key));
      },
      skip(m, reason) {
        commit(skipIn(queueRef.current, { key: meterKey(m.meter_id, competence), condominiumId: route?.condominium.id ?? 0, reason, at: new Date().toISOString() }));
      },
      unskip(m) {
        commit(unskip(queueRef.current, meterKey(m.meter_id, competence)));
      },
      async markHere() {
        if (!building) return false;
        const here = position ?? (await currentPosition());
        if (!here) return false;
        const { saved } = await api.markLocation(building.id, { latitude: here.latitude, longitude: here.longitude });
        await refreshBuildings();
        return saved;
      },
    }),
    [competence, position, buildings, buildingsError, locating, building, refreshBuildings, route, routeError, routeLoading, reloadRoute, queue, meterState, sendAll, commit, attempt, api],
  );

  return <WorkContext.Provider value={value}>{children}</WorkContext.Provider>;
}

export function useWork(): Work {
  const value = useContext(WorkContext);
  if (!value) throw new Error('useWork fora do WorkProvider');
  return value;
}
