import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { ApiError } from '../api/client';
import type { Building, Meter, Route } from '../api/leituras';
import { useAuth } from '../auth/AuthContext';
import { copies, copyKey, PREFETCH_MAX } from './copies';
import { currentPosition } from './location';
import { freshOrCopy, isOfflineError } from './offlineCopy';
import {
  afterAttempt,
  dropLocation,
  dropOldSkips,
  EMPTY,
  isOffline,
  put,
  putLocation,
  remove,
  sendable,
  skip as skipIn,
  storage,
  unskip,
  type QueueItem,
  type QueueState,
} from './queue';
import { useAutoSend } from './useAutoSend';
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
  sendAll(condominiumId?: number | null, onlyWaiting?: boolean): Promise<SendSummary>;
  discard(key: string): void;
  skip(m: Meter, reason: string): void;
  unskip(m: Meter): void;
  /** 'saved' = gravado no ERP; 'had' = o prédio já tinha ponto; 'later' = sem internet, vai junto com as leituras. */
  markHere(): Promise<'saved' | 'had' | 'later'>;
  /** Hora da cópia mostrada quando não há internet (lista de prédios ou relógios); null = dados do ERP agora. */
  staleAt: string | null;
  /** Leituras e posições guardadas que ainda vão sozinhas para o ERP. */
  waiting: number;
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
  const [lastChosen, setLastChosen] = useState<number | null>(null);
  const [route, setRoute] = useState<Route | null>(null);
  const [routeError, setRouteError] = useState<ApiError | null>(null);
  const [routeLoading, setRouteLoading] = useState(false);
  const [buildingsStale, setBuildingsStale] = useState<string | null>(null);
  const [routeStale, setRouteStale] = useState<string | null>(null);
  const prefetched = useRef(false);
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
      const { data, stale } = await freshOrCopy(copies, me?.id ?? null, copyKey.buildings(competence), () => api.buildings(here, competence));
      setBuildings(data);
      setBuildingsStale(stale);
      setBuildingsError(null);
      if (stale === null) void prefetchRoutes(data);
    } catch (e) {
      setBuildingsError(e instanceof ApiError ? e : new ApiError(0, 'unknown', 'Não foi possível carregar os prédios.'));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [api, competence, me?.id]);

  // Baixa os relógios dos prédios (uma vez por abertura do app, um de cada vez) para abrir qualquer um sem sinal.
  async function prefetchRoutes(list: Building[]) {
    if (prefetched.current || !me) return;
    prefetched.current = true;
    for (const b of list.filter((x) => x.meters > 0).slice(0, PREFETCH_MAX)) {
      try {
        await copies.save(me.id, copyKey.route(b.id, competence), await api.route(b.id, competence));
      } catch (e) {
        if (isOfflineError(e)) {
          prefetched.current = false;
          return;
        }
      }
    }
  }

  useEffect(() => {
    if (!me) return;
    void refreshBuildings();
  }, [refreshBuildings, me]);

  // O prédio escolhido à mão fica guardado: sem localização ou sem sinal, o app abre nele de novo.
  useEffect(() => {
    if (!me) return;
    void copies.load<number>(me.id, copyKey.chosen).then((saved) => {
      if (saved && typeof saved.data === 'number') setLastChosen(saved.data);
    });
  }, [me]);

  const building = useMemo(() => {
    if (!buildings || buildings.length === 0) return null;
    if (chosen !== null) return buildings.find((b) => b.id === chosen) ?? null;
    // Sem prédio pela localização (ou sem GPS no subsolo), volta ao último escolhido à mão.
    return buildings.find((b) => b.here) ?? (lastChosen !== null ? (buildings.find((b) => b.id === lastChosen) ?? null) : null);
  }, [buildings, chosen, lastChosen]);

  const reloadRoute = useCallback(async () => {
    if (!building) {
      setRoute(null);
      return;
    }
    setRouteLoading(true);
    try {
      const { data, stale } = await freshOrCopy(copies, me?.id ?? null, copyKey.route(building.id, competence), () => api.route(building.id, competence));
      setRoute(data);
      setRouteStale(stale);
      setRouteError(null);
    } catch (e) {
      setRouteError(e instanceof ApiError ? e : new ApiError(0, 'unknown', 'Não foi possível carregar os relógios.'));
    } finally {
      setRouteLoading(false);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [api, building, competence, me?.id]);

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
    async (condominiumId: number | null = null, onlyWaiting = false): Promise<SendSummary> => {
      // No envio sozinho, a leitura recusada pelo ERP fica para a pessoa corrigir (não insiste a cada 30 s).
      const items = queueRef.current.items.filter((i) => (condominiumId === null || i.condominium.id === condominiumId) && (!onlyWaiting || i.error === null));
      const summary: SendSummary = { sent: 0, flagged: 0, failed: 0, waiting: 0, skipped: 0, condominium: items[0]?.condominium.name ?? building?.name ?? '' };
      if (sending.current) return { ...summary, waiting: items.length };
      sending.current = true;
      try {
        let offline = false;
        for (const item of items) {
          // Sem internet na primeira, as outras nem tentam (cada tentativa espera o tempo de resposta).
          if (offline) {
            summary.waiting++;
            continue;
          }
          const result = await attempt(item);
          if (result === 'sent') {
            summary.sent++;
            if (item.flagged) summary.flagged++;
          } else if (result === 'failed') summary.failed++;
          else {
            summary.waiting++;
            offline = true;
          }
        }
        for (const loc of queueRef.current.locations) {
          if (offline) break;
          try {
            await api.markLocation(loc.condominiumId, { latitude: loc.latitude, longitude: loc.longitude });
            commit(dropLocation(queueRef.current, loc.condominiumId));
          } catch (e) {
            if (isOffline(e)) offline = true;
            // Prédio fora do escopo ou já com ponto: a posição não serve mais.
            else commit(dropLocation(queueRef.current, loc.condominiumId));
          }
        }
      } finally {
        sending.current = false;
      }
      summary.skipped = queueRef.current.skips.filter((s) => condominiumId === null || s.condominiumId === condominiumId).length;
      if (summary.sent > 0) void reloadRoute();
      return summary;
    },
    [api, attempt, building, commit, reloadRoute],
  );

  // Ao abrir o app, ao voltar para ele e a cada 30 s enquanto houver algo guardado: o sinal volta sozinho (ADR 0788).
  const waiting = sendable(queue);
  useAutoSend(waiting, async () => {
    const before = waiting;
    const summary = await sendAll(null, true);
    if (summary.sent > 0 || before !== sendable(queueRef.current)) void refreshBuildings();
  }, !!me && queue.userId === me.id);

  const value = useMemo<Work>(
    () => ({
      competence,
      position,
      buildings,
      buildingsError,
      locating,
      building,
      chooseBuilding: (id) => {
        setChosen(id);
        if (me) void copies.save(me.id, copyKey.chosen, id);
      },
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
        if (!building) throw new Error('Sem prédio');
        const here = position ?? (await currentPosition());
        if (!here) throw new Error('Sem localização');
        try {
          const { saved } = await api.markLocation(building.id, { latitude: here.latitude, longitude: here.longitude });
          await refreshBuildings();
          return saved ? 'saved' : 'had';
        } catch (e) {
          if (!isOffline(e)) throw e;
          commit(putLocation(queueRef.current, { condominiumId: building.id, latitude: here.latitude, longitude: here.longitude, at: new Date().toISOString() }));
          return 'later';
        }
      },
      staleAt: routeStale ?? buildingsStale,
      waiting,
    }),
    [competence, position, buildings, buildingsError, locating, building, refreshBuildings, route, routeError, routeLoading, reloadRoute, queue, meterState, sendAll, commit, attempt, api, me, routeStale, buildingsStale, waiting],
  );

  return <WorkContext.Provider value={value}>{children}</WorkContext.Provider>;
}

export function useWork(): Work {
  const value = useContext(WorkContext);
  if (!value) throw new Error('useWork fora do WorkProvider');
  return value;
}
