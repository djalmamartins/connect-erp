import { useEffect, useRef } from 'react';
import { AppState } from 'react-native';

/**
 * Envio automático do que ficou guardado no celular (ADR 0788). Enquanto houver algo esperando, tenta de novo a cada
 * `everyMs` (o sinal volta sozinho no meio do prédio) e também quando a pessoa volta para o app. Nada é enviado em
 * paralelo: quem chama já ignora um envio em andamento. Este arquivo é igual nos apps da equipe: copiar sem mudar.
 */
export const AUTO_SEND_MS = 30_000;

export function useAutoSend(waiting: number, send: () => Promise<unknown>, enabled = true, everyMs = AUTO_SEND_MS): void {
  const sendRef = useRef(send);
  sendRef.current = send;

  useEffect(() => {
    if (!enabled || waiting === 0) return undefined;
    const first = setTimeout(() => void sendRef.current(), 1500);
    const timer = setInterval(() => {
      if (AppState.currentState === 'active') void sendRef.current();
    }, everyMs);
    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'active') void sendRef.current();
    });
    return () => {
      clearTimeout(first);
      clearInterval(timer);
      sub.remove();
    };
  }, [enabled, waiting > 0, everyMs]); // eslint-disable-line react-hooks/exhaustive-deps
}
