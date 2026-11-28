import { useFocusEffect } from 'expo-router';
import { useCallback, useRef } from 'react';
import type { PortariaApi } from '../api/portaria';
import { useAuth, useGuard } from '../auth/AuthContext';
import { useResource, type Resource } from './useResource';

/**
 * Carrega da API do turno, recarrega ao voltar para a tela e, se o turno venceu, volta ao PIN (useGuard).
 * Uso: const summary = usePortaria((api) => api.summary()).
 */
export function usePortaria<T>(load: (api: PortariaApi) => Promise<T>, deps: unknown[] = []): Resource<T> {
  const { api } = useAuth();
  const guard = useGuard();
  const resource = useResource(() => guard(() => load(api)), deps);
  const first = useRef(true);
  useFocusEffect(
    useCallback(() => {
      if (first.current) {
        first.current = false;
        return;
      }
      void resource.reload();
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []),
  );
  return resource;
}
