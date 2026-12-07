import Ionicons from '@expo/vector-icons/Ionicons';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { router, useLocalSearchParams, type Href } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { useEffect, useMemo, useRef, useState } from 'react';
import { ActivityIndicator, Image, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, useWindowDimensions, View, type LayoutRectangle, type TextInputInstance } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { Meter } from '../../src/api/leituras';
import { today } from '../../src/lib/format';
import { currentPosition } from '../../src/lib/location';
import { cropToFrame, frameOnPhoto, ocrAvailable, readFrame, shrinkForUpload, squareAround } from '../../src/lib/ocr';
import { AUTO_DECIMALS, checkConsumption, consumption, formatReading, guessReading, KIND_LABEL, KIND_METER, maskReading, meterKey, unitSiblings, parseReading, toInput, toMaskedInput, type Check } from '../../src/lib/reading';
import { useWork } from '../../src/lib/WorkContext';
import { colors, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Body, Button, Card, Loading } from '../../src/ui/kit';
import { KindIcon } from '../../src/ui/parts';

/** cropped: já recortada no quadrado e pequena (ADR 0784), vai assim para o ERP. */
type Shot = { uri: string; width: number; height: number; cropped?: boolean };

/** Topo da moldura dos números, em fração da altura da tela. */
const FRAME_TOP = 0.34;

/** Leitura ao mirar (ADR 0784): intervalo entre as tentativas e quantas leituras iguais seguidas preenchem sozinho. */
const AIM_INTERVAL_MS = 900;
const AIM_MATCHES = 2;

/**
 * Leitura de um relógio (ADR 0695): câmera com a moldura nos números, leitura dos números na foto no próprio
 * celular e a conferência (número em caixas para corrigir, consumo e aviso quando foge da média). Confirmar guarda
 * no celular e manda ao ERP na hora; sem internet, vai depois. Depois volta para a lista do prédio, onde a pessoa escolhe o próximo (ADR 0788).
 */
export default function Leitura() {
  const { meterId } = useLocalSearchParams<{ meterId: string }>();
  const work = useWork();
  const meter = work.route?.meters.find((m) => m.meter_id === Number(meterId)) ?? null;
  // Reabrindo uma leitura guardada ou já no ERP: começa pela conferência com o número dela (e a foto guardada).
  const start = useMemo(() => {
    if (!meter) return { known: '', photo: null as string | null };
    const local = work.queue.items.find((i) => i.key === meterKey(meter.meter_id, work.competence));
    // Já na máscara do tipo (vírgula automática da água e do gás, ADR 0784).
    const saved = local ? parseReading(local.input.reading) : meter.reading ? meter.reading.reading : null;
    return { known: toMaskedInput(saved, AUTO_DECIMALS[meter.kind]), photo: local?.photoUri ?? null };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [meterId, meter === null]);
  const [shot, setShot] = useState<Shot | null>(start.photo ? { uri: start.photo, width: 0, height: 0 } : null);
  const [phase, setPhase] = useState<'camera' | 'check'>(start.known ? 'check' : 'camera');
  const [ocr, setOcr] = useState<number | null>(null);
  const [value, setValue] = useState(start.known);

  // A rota pode chegar depois (app aberto direto nesta tela): aplica quando chegar.
  useEffect(() => {
    if (!start.known) return;
    setValue(start.known);
    setPhase('check');
    if (start.photo) setShot({ uri: start.photo, width: 0, height: 0 });
  }, [start]);

  if (!meter || !work.route) {
    return (
      <View style={[styles.fill, { backgroundColor: colors.canvas }]}>
        {work.routeLoading ? <Loading /> : <Body muted style={{ padding: space[5] }}>Relógio não encontrado neste prédio.</Body>}
      </View>
    );
  }

  return phase === 'camera' ? (
    <CameraStep
      meter={meter}
      onShot={(s, guess) => {
        setShot(s);
        setOcr(guess);
        setValue(guess !== null ? toMaskedInput(guess, AUTO_DECIMALS[meter.kind]) : '');
        setPhase('check');
      }}
      onTypeInstead={() => setPhase('check')}
      onSkip={async () => {
        const choice = await dialog.choose({
          title: `Pular ${meter.unit_label}?`,
          message: 'Fica marcado como pulado neste celular, para fazer depois. O ERP continua mostrando o relógio sem leitura.',
          options: [{ label: 'Sem acesso ao relógio' }, { label: 'Relógio quebrado ou ilegível' }, { label: 'Outro motivo' }],
        });
        if (choice === null) return;
        work.skip(meter, ['Sem acesso ao relógio', 'Relógio quebrado ou ilegível', 'Outro motivo'][choice]);
        backToList();
      }}
    />
  ) : (
    <CheckStep meter={meter} shot={shot} ocr={ocr} value={value} setValue={setValue} onRetake={() => setPhase('camera')} />
  );

  /** Volta para a lista do prédio, onde a pessoa escolhe o próximo relógio (ADR 0788). */
  function backToList() {
    if (router.canGoBack()) router.back();
    else router.replace('/predios' as Href);
  }
}

/* ------------------------------------------------------------------ câmera */

function CameraStep({ meter, onShot, onTypeInstead, onSkip }: { meter: Meter; onShot: (s: Shot, guess: number | null) => void; onTypeInstead: () => void; onSkip: () => void }) {
  const insets = useSafeAreaInsets();
  const { width } = useWindowDimensions();
  const [permission, requestPermission] = useCameraPermissions();
  const camera = useRef<CameraView>(null);
  const [ready, setReady] = useState(false);
  const [busy, setBusy] = useState(false);
  const [torch, setTorch] = useState(false);
  const [view, setView] = useState<LayoutRectangle | null>(null);
  const frameWidth = Math.min(width - 64, 320);
  const frameHeight = Math.round(frameWidth * 0.32);
  // Leitura ao mirar: o que foi visto por último, para mostrar na tela enquanto confirma.
  const [seen, setSeen] = useState<number | null>(null);
  const working = useRef(false);
  const done = useRef(false);
  const box = (v: LayoutRectangle) => ({ x: (v.width - frameWidth) / 2, y: v.height * FRAME_TOP, width: frameWidth, height: frameHeight });

  useEffect(() => {
    if (permission && !permission.granted && permission.canAskAgain) void requestPermission();
  }, [permission, requestPermission]);

  // Leitura ao mirar (ADR 0784): só onde a leitura existe (versão instalada, não o Expo Go). Tira fotos sem som a cada
  // AIM_INTERVAL_MS, lê os números dentro da moldura e, quando o mesmo número aparece AIM_MATCHES vezes seguidas,
  // usa aquela foto e abre a conferência com o número preenchido. A pessoa ainda confere antes de enviar.
  useEffect(() => {
    if (!ocrAvailable() || !ready || !view) return;
    let stopped = false;
    let last: number | null = null;
    let matches = 0;
    const timer = setInterval(() => {
      if (stopped || done.current || working.current || !camera.current) return;
      working.current = true;
      void (async () => {
        try {
          const photo = await camera.current!.takePictureAsync({ quality: 0.7, exif: false, shutterSound: false });
          if (stopped || done.current) return;
          const s = { uri: photo.uri, width: photo.width, height: photo.height };
          const texts = await readFrame(s.uri, s, frameOnPhoto(view, s, box(view)), false);
          const guess = guessReading(texts, meter.previous_reading, meter.average).value;
          matches = guess !== null && guess === last ? matches + 1 : guess !== null ? 1 : 0;
          last = guess;
          if (!stopped) setSeen(guess);
          if (guess !== null && matches >= AIM_MATCHES && !stopped && !done.current) {
            done.current = true;
            onShot(await cropToFrame(s.uri, s, frameOnPhoto(view, s, squareAround(view, box(view)), 0)), guess);
          }
        } catch {
          // Foto ou leitura falhou nesta volta: tenta na próxima.
        } finally {
          working.current = false;
        }
      })();
    }, AIM_INTERVAL_MS);
    return () => {
      stopped = true;
      clearInterval(timer);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [ready, view, meter.meter_id]);

  async function take() {
    if (!camera.current || busy || done.current) return;
    setBusy(true);
    // Espera a volta da leitura ao mirar terminar, para a câmera não tirar duas fotos ao mesmo tempo.
    for (let i = 0; working.current && i < 30; i++) await new Promise((r) => setTimeout(r, 100));
    if (done.current) return;
    working.current = true;
    try {
      const photo = await camera.current.takePictureAsync({ quality: 0.85, exif: false, shutterSound: false });
      const s = { uri: photo.uri, width: photo.width, height: photo.height };
      let guess: number | null = null;
      if (ocrAvailable() && view) {
        // A moldura fica centralizada, com o topo a 34% da altura da tela (como no desenho abaixo).
        const texts = await readFrame(s.uri, s, frameOnPhoto(view, s, box(view)));
        guess = guessReading(texts, meter.previous_reading, meter.average).value;
      }
      done.current = true;
      // Guarda só o quadrado verde, pequeno (ADR 0784); a leitura dos números usou a foto inteira, acima.
      onShot(view ? await cropToFrame(s.uri, s, frameOnPhoto(view, s, squareAround(view, box(view)), 0)) : s, guess);
    } catch {
      await dialog.notice({ title: 'Não deu para tirar a foto', message: 'Tente de novo ou digite o número.', tone: 'error' });
    } finally {
      working.current = false;
      setBusy(false);
    }
  }

  if (!permission) return <View style={[styles.fill, styles.dark]} />;
  if (!permission.granted) {
    return (
      <View style={[styles.fill, styles.dark, styles.center, { padding: space[6], gap: space[4] }]}>
        <Ionicons name="camera-outline" size={44} color="#fff" />
        <Text style={styles.darkTitle}>Sem acesso à câmera</Text>
        <Text style={styles.darkText}>Libere a câmera para o Connect Leituras nos Ajustes do celular, ou digite o número do relógio.</Text>
        <Button title="Digitar à mão" onPress={onTypeInstead} />
        <Button title="Voltar" variant="secondary" onPress={() => router.back()} />
      </View>
    );
  }

  return (
    <View style={[styles.fill, styles.dark]} onLayout={(e) => setView(e.nativeEvent.layout)}>
      <StatusBar style="light" />
      <CameraView ref={camera} style={StyleSheet.absoluteFill} facing="back" enableTorch={torch} onCameraReady={() => setReady(true)} />
      {view ? (
        // Quadrado verde = o que fica guardado na foto; a faixa clara dentro dele = onde ficam os números.
        <View pointerEvents="none" style={[styles.square, squareStyle(squareAround(view, box(view)))]}>
          <View style={[styles.band, { width: frameWidth - 24, height: frameHeight, top: box(view).y - squareAround(view, box(view)).y }]} />
        </View>
      ) : null}
      <View style={[styles.camTop, { paddingTop: insets.top + space[2] }]}>
        <Pressable onPress={() => router.back()} hitSlop={12} accessibilityRole="button" accessibilityLabel="Fechar">
          <Ionicons name="close" size={28} color="#fff" />
        </Pressable>
        <View style={{ alignItems: 'center', flex: 1 }}>
          <Text style={styles.camTitle}>{meter.unit_label || `Relógio ${meter.number}`}</Text>
          <Text style={styles.camSub}>
            {KIND_METER[meter.kind]} nº {meter.number}
          </Text>
          <UnitSwitch meter={meter} dark />
        </View>
        <Pressable onPress={() => setTorch((t) => !t)} hitSlop={12} accessibilityRole="button" accessibilityLabel={torch ? 'Desligar a lanterna' : 'Ligar a lanterna'}>
          <Ionicons name={torch ? 'flash' : 'flash-outline'} size={24} color="#fff" />
        </Pressable>
      </View>
      <View pointerEvents="none" style={[styles.hintWrap, view ? { top: Math.min(view.height * 0.72, squareAround(view, box(view)).y + squareAround(view, box(view)).height + space[4]) } : null]}>
        <Text style={styles.hint}>
          Relógio no <Text style={{ fontFamily: fonts.bold }}>quadrado verde</Text>, números na faixa tracejada.
        </Text>
        <Text style={styles.hintSmall}>
          {ocrAvailable()
            ? seen !== null
              ? `Lendo: ${formatReading(seen)}. Segure parado mais um instante…`
              : 'Segure parado: o app lê sozinho e preenche. Os vermelhos (litros) entram como decimais.'
            : 'No Expo Go o app não lê sozinho: tire a foto e digite o número.'}
        </Text>
      </View>
      <View style={[styles.camBottom, { paddingBottom: insets.bottom + space[5] }]}>
        <Pressable onPress={onTypeInstead} style={styles.camSide} accessibilityRole="button">
          <Text style={styles.camSideText}>Digitar{'\n'}à mão</Text>
        </Pressable>
        <Pressable onPress={() => void take()} disabled={!ready || busy} accessibilityRole="button" accessibilityLabel="Tirar a foto" style={styles.shutter}>
          {busy ? <ActivityIndicator color="#fff" /> : <View style={styles.shutterInner} />}
        </Pressable>
        <Pressable onPress={onSkip} style={styles.camSide} accessibilityRole="button">
          <Text style={styles.camSideText}>Pular{'\n'}(sem acesso)</Text>
        </Pressable>
      </View>
    </View>
  );
}

/* ------------------------------------------------------------------ conferência */

function CheckStep({ meter, shot, ocr, value, setValue, onRetake }: { meter: Meter; shot: Shot | null; ocr: number | null; value: string; setValue: (v: string) => void; onRetake: () => void }) {
  const work = useWork();
  const insets = useSafeAreaInsets();
  const input = useRef<TextInputInstance>(null);
  const [notes, setNotes] = useState('');
  const [saving, setSaving] = useState(false);
  const [zoom, setZoom] = useState(false);
  const parsed = parseReading(value);
  const used = parsed !== null ? consumption(meter.previous_reading, parsed) : null;
  const check: Check | null = used !== null ? checkConsumption(used, meter.average) : null;
  const billed = meter.reading?.billed === true;
  const [intPart, decPart] = useMemo(() => value.split(/[.,]/), [value]);

  useEffect(() => {
    const local = work.queue.items.find((i) => i.key === meterKey(meter.meter_id, work.competence));
    setNotes(local?.input.notes ?? meter.reading?.notes ?? '');
    if (!value) setTimeout(() => input.current?.focus(), 300);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [meter.meter_id]);

  async function confirm() {
    if (parsed === null) {
      await dialog.notice({ title: 'Confira o número', message: 'Use só números, com até 3 casas depois da vírgula.', tone: 'error' });
      return;
    }
    if (used !== null && used < 0) {
      await dialog.notice({
        title: 'Leitura menor que a anterior',
        message: `A anterior foi ${formatReading(meter.previous_reading)}. Confira o número. Se o relógio foi trocado, peça para cadastrar o relógio novo no ERP.`,
        tone: 'error',
      });
      return;
    }
    if (check && check.kind !== 'ok' && check.kind !== 'negative') {
      const go = await dialog.confirm({
        title: check.kind === 'zero' ? 'Consumo zero?' : check.kind === 'spike' ? 'Consumo bem acima da média' : 'Consumo bem abaixo da média',
        message: `${formatReading(used)} ${meter.unit}${check.average ? ` contra a média de ${formatReading(check.average)} ${meter.unit}` : ''}. Se o número está certo, confirme: a leitura vai marcada para a equipe olhar no ERP.`,
        confirm: 'Está certo',
        cancel: 'Corrigir',
        tone: 'info',
      });
      if (!go) return;
    }
    setSaving(true);
    try {
      const here = await currentPosition();
      const photo = shot?.cropped
        ? { uri: shot.uri, name: 'leitura.jpg', type: 'image/jpeg' }
        : shot && shot.width > 0
          ? await shrinkForUpload(shot.uri, shot) : shot ? { uri: shot.uri, name: 'leitura.jpg', type: 'image/jpeg' } : null;
      const key = meterKey(meter.meter_id, work.competence);
      const result = await work.save({
        key,
        input: {
          meter_id: meter.meter_id,
          competence: work.competence,
          reading: value.replace('.', ','),
          read_on: today(),
          ocr_reading: ocr !== null ? toInput(ocr) : null,
          notes: notes.trim() || null,
          latitude: here?.latitude ?? null,
          longitude: here?.longitude ?? null,
        },
        photoUri: photo?.uri ?? null,
        condominium: { id: work.route!.condominium.id, name: work.route!.condominium.name },
        kind: meter.kind,
        unitLabel: meter.unit_label || `Relógio ${meter.number}`,
        meterNumber: meter.number,
        consumption: used ?? 0,
        flagged: !!check && check.kind !== 'ok',
        savedAt: new Date().toISOString(),
        attempts: 0,
        error: null,
      });
      if (result === 'failed') {
        const item = work.queue.items.find((i) => i.key === key);
        await dialog.notice({ title: 'O ERP não aceitou', message: item?.error ?? 'Confira o número e tente de novo. A leitura ficou guardada na aba Enviar.', tone: 'error' });
        return;
      }
      dialog.toast(result === 'sent' ? 'Leitura no ERP' : 'Sem internet: guardada para enviar depois');
      // Sem sequência (ADR 0788): volta para a lista do prédio e a pessoa escolhe o próximo; acabou tudo, a tela de fim.
      const left = work.route!.meters.some((m) => m.meter_id !== meter.meter_id && work.meterState(m) === 'todo');
      if (left) {
        if (router.canGoBack()) router.back();
        else router.replace('/predios' as Href);
      } else router.replace({ pathname: '/enviado', params: { done: '1', condominium: work.route!.condominium.name } } as unknown as Href);
    } finally {
      setSaving(false);
    }
  }

  return (
    <View style={[styles.fill, { backgroundColor: colors.canvas }]}>
      <StatusBar style="dark" />
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={styles.fill}>
        <ScrollView contentContainerStyle={[styles.checkContent, { paddingTop: insets.top + space[2], paddingBottom: insets.bottom + space[6] }]} keyboardShouldPersistTaps="handled">
          <View style={styles.checkTop}>
            <Pressable onPress={shot || !meter.reading ? onRetake : () => router.back()} hitSlop={10} accessibilityRole="button">
              <Text style={styles.link}>‹ {shot || !meter.reading ? 'Câmera' : 'Voltar'}</Text>
            </Pressable>
            <Pressable onPress={() => router.back()} hitSlop={10} accessibilityRole="button" accessibilityLabel="Fechar">
              <Ionicons name="close" size={24} color={colors.text} />
            </Pressable>
          </View>
          <View style={styles.titleRow}>
            <KindIcon kind={meter.kind} size={40} />
            <View style={{ flex: 1 }}>
              <Text style={styles.title}>Conferir a leitura</Text>
              <Text style={styles.sub}>
                {meter.unit_label || `Relógio ${meter.number}`} · {KIND_LABEL[meter.kind]} · nº {meter.number}
              </Text>
            </View>
          </View>
          <UnitSwitch meter={meter} />

          {shot ? (
            <Card style={styles.photoCard} onPress={() => setZoom((z) => !z)} accessibilityLabel="Ampliar a foto">
              <Image source={{ uri: shot.uri }} style={zoom ? styles.photoBig : styles.photo} resizeMode="cover" />
              {!zoom ? (
                <Text style={styles.sub}>
                  Foto guardada com a leitura.{'\n'}Toque para {zoom ? 'reduzir' : 'ampliar'}.
                </Text>
              ) : null}
            </Card>
          ) : null}

          <Card>
            <Text style={styles.sub}>
              {ocr !== null ? `Número lido na foto (${meter.unit}) · toque para corrigir` : `Número do relógio (${meter.unit})`}
            </Text>
            <Pressable onPress={() => input.current?.focus()} style={styles.digits} accessibilityRole="button" accessibilityLabel={`Leitura: ${value || 'vazia'}. Toque para digitar.`}>
              {(intPart ?? '').split('').map((d, i) => (
                <View key={`i${i}`} style={styles.digit}>
                  <Text style={styles.digitText}>{d}</Text>
                </View>
              ))}
              {value.length === 0 ? (
                <View style={[styles.digit, styles.digitEmpty]}>
                  <Text style={[styles.digitText, { color: colors.faint }]}>0</Text>
                </View>
              ) : null}
              {decPart !== undefined ? <Text style={styles.comma}>,</Text> : null}
              {(decPart ?? '').split('').map((d, i) => (
                <View key={`d${i}`} style={[styles.digit, styles.digitRed]}>
                  <Text style={styles.digitText}>{d}</Text>
                </View>
              ))}
            </Pressable>
            <TextInput
              ref={input}
              value={value}
              onChangeText={(t) => setValue(maskReading(t, AUTO_DECIMALS[meter.kind]))}
              keyboardType={AUTO_DECIMALS[meter.kind] > 0 ? 'number-pad' : 'decimal-pad'}
              style={styles.hiddenInput}
              editable={!billed}
              accessibilityLabel="Leitura do relógio"
            />
            <View style={styles.line}>
              <Text style={styles.lineLabel}>Leitura anterior{meter.previous_read_on ? ` (${meter.previous_read_on.slice(8, 10)}/${meter.previous_read_on.slice(5, 7)})` : ''}</Text>
              <Text style={styles.lineValue}>{formatReading(meter.previous_reading)}</Text>
            </View>
            <View style={styles.line}>
              <Text style={styles.lineLabel}>Consumo do mês</Text>
              <Text style={[styles.lineValue, { color: used !== null && used < 0 ? colors.danger : colors.brand }]}>{used !== null ? `${formatReading(used)} ${meter.unit}` : '—'}</Text>
            </View>
            {check ? <CheckBox check={check} unit={meter.unit} /> : null}
            {billed ? <Text style={[styles.sub, { marginTop: space[2] }]}>Esta leitura já foi cobrada no ERP e não muda mais.</Text> : null}
          </Card>

          <Card>
            <Text style={styles.sub}>Observação (opcional)</Text>
            <TextInput value={notes} onChangeText={setNotes} maxLength={255} placeholder="Ex.: relógio embaçado, vazamento aparente" placeholderTextColor={colors.faint} style={styles.notes} multiline />
          </Card>

          {!billed ? <Button title="Confirmar" onPress={() => void confirm()} busy={saving} disabled={parsed === null} /> : null}
          <Button title={shot ? 'Tirar outra foto' : 'Tirar foto do relógio'} variant="secondary" onPress={onRetake} />
        </ScrollView>
      </KeyboardAvoidingView>
    </View>
  );
}

/**
 * Água, gás e energia da mesma unidade lado a lado (ADR 0788): o leiturista que está no 101 faz a água e troca para o
 * gás sem atravessar o prédio. Com um relógio só na unidade, mostra só o tipo. Feito ou guardado aparece com ✓.
 */
function UnitSwitch({ meter, dark = false }: { meter: Meter; dark?: boolean }) {
  const work = useWork();
  const siblings = work.route ? unitSiblings(work.route.meters, meter) : [meter];
  return (
    <View style={[styles.switchRow, dark ? styles.switchRowDark : null]} accessibilityRole="tablist">
      {siblings.map((m) => {
        const current = m.meter_id === meter.meter_id;
        const state = work.meterState(m);
        const done = state === 'done' || state === 'pending';
        return (
          <Pressable
            key={m.meter_id}
            onPress={() => (current ? undefined : router.replace(`/leitura/${m.meter_id}` as Href))}
            accessibilityRole="tab"
            accessibilityState={{ selected: current }}
            accessibilityLabel={`${KIND_LABEL[m.kind]}${done ? ', já lido' : ''}`}
            hitSlop={6}
            style={[styles.switchPill, dark ? styles.switchPillDark : null, current ? (dark ? styles.switchPillOn : styles.switchPillOnLight) : null]}
          >
            {done ? <Ionicons name="checkmark" size={14} color={current ? (dark ? colors.text : '#fff') : dark ? '#fff' : colors.success} /> : null}
            <Text style={[styles.switchText, (dark && !current) || (!dark && current) ? { color: '#fff' } : null]}>{KIND_LABEL[m.kind]}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

function CheckBox({ check, unit }: { check: Check; unit: string }) {
  if (check.kind === 'negative') {
    return <Text style={[styles.box, styles.boxBad]}>Menor que a leitura anterior. Confira o número.</Text>;
  }
  if (check.kind === 'ok') {
    return <Text style={[styles.box, styles.boxOk]}>✓ Dentro do normal.{check.average ? ` A média dos últimos meses é ${formatReading(check.average)} ${unit}.` : ''}</Text>;
  }
  const text =
    check.kind === 'zero'
      ? 'Consumo zero: confira se o relógio está parado.'
      : check.kind === 'spike'
        ? `${formatReading(check.ratio ?? 0, 1)}× a média de ${formatReading(check.average ?? 0)} ${unit}. Pode ser vazamento ou número errado.`
        : `Bem abaixo da média de ${formatReading(check.average ?? 0)} ${unit}.`;
  return <Text style={[styles.box, styles.boxWarn]}>{text}</Text>;
}

const styles = StyleSheet.create({
  fill: { flex: 1 },
  dark: { backgroundColor: '#0e1412' },
  center: { alignItems: 'center', justifyContent: 'center' },
  darkTitle: { fontFamily: fonts.bold, fontSize: 20, color: '#fff' },
  darkText: { fontFamily: fonts.regular, fontSize: 15, color: 'rgba(255,255,255,0.8)', textAlign: 'center', lineHeight: 21 },
  square: { position: 'absolute', borderWidth: 3, borderColor: '#39d17f', borderRadius: 14, alignItems: 'center', shadowColor: '#000', shadowOpacity: 0.5, shadowRadius: 8 },
  band: { position: 'absolute', borderWidth: 1.5, borderColor: 'rgba(255,255,255,0.85)', borderStyle: 'dashed', borderRadius: 8 },
  camTop: { position: 'absolute', top: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'center', paddingHorizontal: space[4], gap: space[3] },
  camTitle: { fontFamily: fonts.bold, fontSize: 17, color: '#fff' },
  camSub: { fontFamily: fonts.regular, fontSize: 12, color: 'rgba(255,255,255,0.8)' },
  switchRow: { flexDirection: 'row', gap: space[2], alignSelf: 'center', marginTop: space[2] },
  switchRowDark: { marginTop: 8 },
  switchPill: { flexDirection: 'row', alignItems: 'center', gap: 4, borderRadius: radius.pill, paddingHorizontal: 14, paddingVertical: 6, borderWidth: 1, borderColor: colors.border, backgroundColor: colors.surface },
  switchPillDark: { borderColor: 'rgba(255,255,255,0.5)', backgroundColor: 'rgba(0,0,0,0.35)' },
  switchPillOn: { backgroundColor: '#fff', borderColor: '#fff' },
  switchPillOnLight: { backgroundColor: colors.brand, borderColor: colors.brand },
  switchText: { fontFamily: fonts.semibold, fontSize: 13, color: colors.text },
  hintWrap: { position: 'absolute', top: '62%', left: space[6], right: space[6], alignItems: 'center', gap: 4 },
  hint: { fontFamily: fonts.regular, fontSize: 15, color: '#fff', textAlign: 'center' },
  hintSmall: { fontFamily: fonts.regular, fontSize: 13, color: 'rgba(255,255,255,0.75)', textAlign: 'center' },
  camBottom: { position: 'absolute', bottom: 0, left: 0, right: 0, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-around' },
  camSide: { width: 90, alignItems: 'center' },
  camSideText: { fontFamily: fonts.medium, fontSize: 13, color: '#fff', textAlign: 'center' },
  shutter: { width: 78, height: 78, borderRadius: 39, borderWidth: 5, borderColor: '#fff', alignItems: 'center', justifyContent: 'center' },
  shutterInner: { width: 60, height: 60, borderRadius: 30, backgroundColor: '#fff' },
  checkContent: { paddingHorizontal: space[4], gap: space[3] },
  checkTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  link: { fontFamily: fonts.semibold, fontSize: 15, color: colors.brand },
  titleRow: { flexDirection: 'row', alignItems: 'center', gap: space[3] },
  title: { fontFamily: fonts.bold, fontSize: 24, color: colors.text },
  sub: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
  photoCard: { flexDirection: 'row', alignItems: 'center', gap: space[3], flexWrap: 'wrap' },
  photo: { width: 110, height: 74, borderRadius: 10, backgroundColor: '#1b1f24' },
  photoBig: { width: '100%', aspectRatio: 3 / 4, borderRadius: 10, backgroundColor: '#1b1f24' },
  digits: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'flex-end', gap: 4, marginTop: space[2], minHeight: 52 },
  digit: { width: 34, height: 48, borderRadius: 8, backgroundColor: colors.text, alignItems: 'center', justifyContent: 'center' },
  digitRed: { backgroundColor: colors.danger },
  digitEmpty: { backgroundColor: colors.surfaceMuted },
  digitText: { fontFamily: fonts.bold, fontSize: 26, color: '#fff', fontVariant: ['tabular-nums'] },
  comma: { fontFamily: fonts.bold, fontSize: 28, color: colors.text, marginHorizontal: 1 },
  hiddenInput: { position: 'absolute', opacity: 0, height: 1, width: 1 },
  line: { flexDirection: 'row', justifyContent: 'space-between', marginTop: space[3] },
  lineLabel: { fontFamily: fonts.regular, fontSize: 14, color: colors.muted },
  lineValue: { fontFamily: fonts.bold, fontSize: 15, color: colors.text },
  box: { marginTop: space[3], borderRadius: 10, padding: space[3], fontFamily: fonts.medium, fontSize: 13, lineHeight: 19, overflow: 'hidden' },
  boxOk: { backgroundColor: colors.successSoft, color: '#0b5e35' },
  boxWarn: { backgroundColor: colors.warningSoft, color: colors.warning },
  boxBad: { backgroundColor: colors.dangerSoft, color: colors.danger },
  notes: { marginTop: space[2], minHeight: 44, borderRadius: 10, borderWidth: 1, borderColor: colors.border, padding: space[3], fontFamily: fonts.regular, fontSize: 15, color: colors.text },
});

function squareStyle(r: { x: number; y: number; width: number; height: number }) {
  return { left: r.x, top: r.y, width: r.width, height: r.height };
}
