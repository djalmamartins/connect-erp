import Ionicons from '@expo/vector-icons/Ionicons';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { type ImageURISource, Pressable, StyleSheet, Text, View } from 'react-native';
import { ApiError } from '../../src/api/client';
import type { Inspection, InspectionItem, InspectionSituation } from '../../src/api/team';
import { useAuth } from '../../src/auth/AuthContext';
import { answered, blockers, bySection, cancelReasonError, checkinLabel, choicesFor, crewLine, isOpenIssue, needsNote, needsPhoto, noteError, photoPath, SITUATION_COLOR, SITUATION_LABEL, situationOf, visibleItems } from '../../src/lib/inspection';
import { currentPosition } from '../../src/lib/location';
import { pickPhoto } from '../../src/lib/photo';
import { useResource } from '../../src/lib/useResource';
import { colors, fonts, radius, space } from '../../src/theme';
import { dialog } from '../../src/ui/Dialog';
import { Button, Card, ErrorBox, Field, Loading, Screen, SectionTitle } from '../../src/ui/kit';
import { PhotoStrip } from '../../src/ui/PhotoStrip';
import { inspectionRef, inspectionWithPending, SAVED_TOAST, useCopy } from '../../src/lib/meuDiaOffline';
import { useOutbox } from '../../src/lib/OutboxContext';
import { OfflineBanner } from '../../src/ui/OfflineBanner';

/**
 * Vistoria pelo app (ADR 0663), no mesmo jeito do quadro do ERP (ADR 0723): situação de cada item (Conforme, Com
 * problema, Em andamento, Resolvido, Não se aplica), quem cuida do item e o dia no Meu Dia, foto por item e Concluir.
 * Concluída, os problemas continuam aqui até ficarem Resolvido. Tudo pelas rotas /inspections, com as mesmas regras da tela de vistoria do ERP (permissão, acesso ao
 * condomínio, foto obrigatória). Ao concluir, o servidor resolve o chamado da vistoria e abre o das pendências.
 */
export default function InspectionScreen() {
  const { api } = useAuth();
  const { id: rawId } = useLocalSearchParams<{ id: string }>();
  const id = Number(rawId);
  // Vistoria começada segue sem internet (ADR 0791): abre da cópia, e respostas, fotos e Concluir vão pela caixa de saída.
  const outbox = useOutbox();
  const copy = useCopy();
  const resource = useResource(() => copy.withCopy(inspectionRef(id), () => api.inspection(id)), [id]);
  const [data, setData] = useState<Inspection | null>(null);
  const waiting = outbox.forRef(inspectionRef(id)).filter((i) => i.error === null).length;
  const waitingBefore = useRef(waiting);
  useEffect(() => {
    if (waiting < waitingBefore.current) void resource.reload();
    waitingBefore.current = waiting;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [waiting]);
  const [summary, setSummary] = useState('');
  const [busy, setBusy] = useState(false);
  const [cancelling, setCancelling] = useState(false);
  const [reason, setReason] = useState('');
  const [onlyIssues, setOnlyIssues] = useState(false);

  useEffect(() => {
    if (resource.data) setData(resource.data);
  }, [resource.data]);

  if (resource.loading && !data) return <Loading />;
  if (resource.error && !data) {
    return (
      <Screen back title="Vistoria">
        <ErrorBox error={resource.error} onRetry={() => void resource.reload()} />
      </Screen>
    );
  }
  if (!data) return <Loading />;
  const insp = inspectionWithPending(data, outbox.state.items);
  const done = answered(insp.items);
  const missing = blockers(insp.items);

  async function save(item: InspectionItem, situation: InspectionSituation, note: string): Promise<boolean> {
    const error = noteError(situation, note);
    if (error) {
      await dialog.notice({ title: 'Falta a descrição', message: error, tone: 'error' });
      return false;
    }
    try {
      // Servidor antigo sem o quadro (sem item.situation) recebe a resposta pela rota de antes (no envio).
      const done = await outbox.submit<Inspection>({
        kind: 'insp-board',
        label: `Vistoria: ${item.label}`,
        ref: inspectionRef(insp.id),
        payload: { inspectionId: insp.id, itemId: item.id, situation, note, legacy: item.situation === undefined },
      });
      if (done.kind === 'sent') setData(done.result);
      else dialog.toast(SAVED_TOAST);
      return true;
    } catch (e) {
      await dialog.notice({ title: 'Não deu para salvar', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
      return false;
    }
  }

  async function photo(item: InspectionItem) {
    const choice = await dialog.choose({
      title: 'Foto do item',
      message: item.label,
      options: [
        { label: 'Tirar foto', icon: 'camera-outline' },
        { label: 'Escolher da galeria', icon: 'images-outline' },
      ],
    });
    if (choice === null) return;
    const file = await pickPhoto(choice === 0 ? 'camera' : 'library');
    if (!file) return;
    try {
      const position = await currentPosition();
      const done = await outbox.submit({
        kind: 'insp-photo',
        label: `Foto da vistoria: ${item.label}`,
        ref: inspectionRef(insp.id),
        payload: { inspectionId: insp.id, itemId: item.id, position: position ? { latitude: position.latitude, longitude: position.longitude } : null },
        files: [file],
      });
      if (done.kind === 'saved') {
        dialog.toast('Sem internet: foto guardada no celular, vai sozinha');
        return;
      }
      setData(await api.inspection(insp.id));
      dialog.toast('Foto enviada');
    } catch (e) {
      await dialog.notice({ title: 'A foto não foi enviada', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    }
  }

  async function removePhoto(item: InspectionItem, index: number) {
    const target = item.photos[index];
    if (!target) return;
    if (target.id < 0) {
      await dialog.notice({ title: 'Foto ainda no celular', message: 'Esta foto vai para o ERP quando o sinal voltar. Para tirar, espere ela chegar.', tone: 'info' });
      return;
    }
    const ok = await dialog.confirm({
      title: 'Remover esta foto?',
      message: `Ela sai do item "${item.label}" e o arquivo é apagado.`,
      confirm: 'Remover foto',
      undo: false,
      undoText: 'Para repor, tire a foto de novo.',
    });
    if (!ok) return;
    try {
      setData(await api.deletePhoto(insp.id, target.id));
      dialog.toast('Foto removida');
    } catch (e) {
      await dialog.notice({ title: 'A foto não foi removida', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    }
  }

  async function complete() {
    if (missing.length > 0) {
      await dialog.notice({ title: 'Ainda falta', message: missing.slice(0, 5).join('\n') + (missing.length > 5 ? `\ne mais ${missing.length - 5}.` : ''), tone: 'error' });
      return;
    }
    const ok = await dialog.confirm({
      title: 'Concluir a vistoria?',
      message: open > 0 ? `${open} itens com problema viram um chamado de pendências e continuam aqui até ficarem Resolvido.` : 'Todos os itens estão respondidos.',
      confirm: 'Concluir',
      tone: 'info',
    });
    if (!ok) return;
    setBusy(true);
    try {
      const done = await outbox.submit<Inspection>({ kind: 'insp-complete', label: `Concluir a vistoria de ${insp.condominium}`, ref: inspectionRef(insp.id), payload: { inspectionId: insp.id, summary } });
      if (done.kind === 'saved') {
        dialog.toast('Sem internet: a conclusão vai depois das respostas e das fotos');
        return;
      }
      setData(done.result);
      dialog.toast('Vistoria concluída');
    } catch (e) {
      await dialog.notice({ title: 'Não deu para concluir', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  async function cancel() {
    const error = cancelReasonError(reason);
    if (error) {
      await dialog.notice({ title: 'Falta o motivo', message: error, tone: 'error' });
      return;
    }
    const ok = await dialog.confirm({
      title: 'Cancelar a vistoria?',
      message: 'As respostas e as fotos ficam guardadas, mas a vistoria não pode mais ser concluída. Para visitar de novo, comece outra.',
      confirm: 'Cancelar vistoria',
      undo: false,
    });
    if (!ok) return;
    setBusy(true);
    try {
      setData(await api.cancelInspection(insp.id, reason));
      setCancelling(false);
      dialog.toast('Vistoria cancelada');
    } catch (e) {
      await dialog.notice({ title: 'Não deu para cancelar', message: e instanceof ApiError ? e.message : 'Tente de novo.', tone: 'error' });
    } finally {
      setBusy(false);
    }
  }

  const finished = insp.status !== 'in_progress';
  const open = insp.items.filter(isOpenIssue).length;
  const resolved = insp.items.filter((i) => situationOf(i) === 'resolved').length;

  return (
    <Screen back eyebrow={`Vistoria · ${insp.template}`} title={insp.condominium} subtitle={checkinLabel(insp)} refreshing={resource.loading} onRefresh={() => void resource.reload()}>
      <OfflineBanner staleAt={copy.staleAt} waiting={waiting} noun={['resposta ou foto guardada', 'respostas e fotos guardadas']} />
      <View style={styles.progressBox}>
        <Text style={styles.progressText}>
          {finished ? (insp.status === 'completed' ? 'Vistoria concluída' : 'Vistoria cancelada') : `${done} de ${insp.items.length} itens respondidos`}
        </Text>
        <View style={styles.track}>
          <View style={[styles.fill, { width: `${insp.items.length ? Math.round((done / insp.items.length) * 100) : 0}%` }]} />
        </View>
        <Text style={styles.progressLine}>
          {insp.counts.ok} conformes · {open} {open === 1 ? 'problema' : 'problemas'} em aberto{resolved > 0 ? ` · ${resolved} resolvido(s)` : ''} · {insp.counts.not_applicable} não se aplica
        </Text>
      </View>

      {finished && open > 0 ? (
        <View style={styles.filter} accessibilityRole="radiogroup">
          {[
            { on: false, label: `Todos (${insp.items.length})` },
            { on: true, label: `Problemas em aberto (${open})` },
          ].map((f) => (
            <Pressable
              key={f.label}
              onPress={() => setOnlyIssues(f.on)}
              accessibilityRole="radio"
              accessibilityState={{ selected: onlyIssues === f.on }}
              style={[styles.chip, onlyIssues === f.on && { backgroundColor: f.on ? colors.danger : colors.brand, borderColor: f.on ? colors.danger : colors.brand }]}
            >
              <Text style={[styles.chipText, onlyIssues === f.on && { color: colors.onBrand }]}>{f.label}</Text>
            </Pressable>
          ))}
        </View>
      ) : null}
      {finished && insp.summary ? (
        <Card>
          <Text style={styles.itemLabel}>Resumo</Text>
          <Text style={styles.note}>{insp.summary}</Text>
        </Card>
      ) : null}

      {bySection(visibleItems(insp.items, finished && onlyIssues)).map((group) => (
        <View key={group.section} style={{ gap: space[2] }}>
          <SectionTitle>{group.section}</SectionTitle>
          {group.items.map((item) => (
            <ItemCard
              key={item.id}
              item={item}
              photos={item.photos.map((p) => (p.id < 0 ? { uri: p.url } : api.photoSource(photoPath(insp.id, p))))}
              choices={item.editable ?? (insp.editable && !finished) ? choicesFor(insp.status, item) : []}
              canPhoto={(item.editable ?? insp.editable) && !finished}
              onSave={save}
              onPhoto={() => void photo(item)}
              onRemovePhoto={(index) => void removePhoto(item, index)}
            />
          ))}
        </View>
      ))}

      {insp.editable && !finished ? (
        <Card>
          <Field label="Resumo da vistoria (opcional)" value={summary} onChangeText={setSummary} multiline maxLength={4000} placeholder="O que o síndico precisa saber" />
          <Button title={missing.length > 0 ? `Concluir (faltam ${missing.length})` : 'Concluir vistoria'} onPress={() => void complete()} busy={busy} />
        </Card>
      ) : null}
      {insp.editable && !finished ? (
        cancelling ? (
          <Card>
            <Field label="Por que a vistoria não vai ser feita" value={reason} onChangeText={setReason} multiline maxLength={1000} placeholder="Ex.: a portaria não liberou a entrada" />
            <Button title="Cancelar vistoria" variant="danger" onPress={() => void cancel()} busy={busy} />
            <Button title="Voltar" variant="secondary" onPress={() => setCancelling(false)} />
          </Card>
        ) : (
          <Button title="Não dá para fazer a vistoria" variant="secondary" onPress={() => setCancelling(true)} />
        )
      ) : (
        <Button title="Voltar para Hoje" variant="secondary" onPress={() => router.navigate('/')} />
      )}
    </Screen>
  );
}

function ItemCard({
  item,
  photos,
  choices,
  canPhoto,
  onSave,
  onPhoto,
  onRemovePhoto,
}: {
  item: InspectionItem;
  photos: ImageURISource[];
  choices: InspectionSituation[];
  canPhoto: boolean;
  onSave: (item: InspectionItem, situation: InspectionSituation, note: string) => Promise<boolean>;
  onPhoto: () => void;
  onRemovePhoto: (index: number) => void;
}) {
  const [draft, setDraft] = useState<InspectionSituation | null>(null);
  const [note, setNote] = useState(item.note ?? '');
  const current = situationOf(item);
  const shown = draft ?? current;
  const photoMissing = needsPhoto(item);
  const editable = choices.length > 0;
  const crew = crewLine(item);

  async function choose(situation: InspectionSituation) {
    if (needsNote(situation) && note.trim().length < 3) {
      setDraft(situation);
      return;
    }
    setDraft(null);
    await onSave(item, situation, note);
  }

  return (
    <Card style={isOpenIssue(item) ? { borderColor: SITUATION_COLOR[current] } : undefined}>
      <View style={styles.itemHead}>
        <Text style={[styles.itemLabel, { flex: 1 }]}>{item.label}</Text>
        <View style={[styles.badge, { backgroundColor: SITUATION_COLOR[current] }]}>
          <Text style={styles.badgeText}>{SITUATION_LABEL[current]}</Text>
        </View>
      </View>
      {crew ? (
        <View style={styles.crew}>
          <Ionicons name="people-outline" size={15} color={colors.muted} />
          <Text style={styles.crewText}>{crew}</Text>
        </View>
      ) : null}
      {editable ? (
        <View style={styles.chips}>
          {choices.map((r) => {
            const active = shown === r;
            const tone = SITUATION_COLOR[r];
            return (
              <Pressable
                key={r}
                onPress={() => void choose(r)}
                accessibilityRole="radio"
                accessibilityState={{ selected: active }}
                style={[styles.chip, active && { backgroundColor: tone, borderColor: tone }]}
              >
                <Text style={[styles.chipText, active && { color: colors.onBrand }]}>{SITUATION_LABEL[r]}</Text>
              </Pressable>
            );
          })}
        </View>
      ) : null}
      {needsNote(shown) && editable ? (
        <>
          <Field label="O que está errado" value={note} onChangeText={setNote} multiline maxLength={1000} placeholder="Ex.: lâmpada queimada no hall do 3º andar" />
          {draft !== null || note !== (item.note ?? '') ? (
            <Button
              title={shown === 'resolved' ? 'Marcar como resolvido' : 'Salvar problema'}
              onPress={() =>
                void onSave(item, shown, note).then((ok) => {
                  if (ok) setDraft(null);
                })
              }
            />
          ) : null}
        </>
      ) : item.note ? (
        <Text style={styles.note}>{item.note}</Text>
      ) : null}
      <View style={styles.photoRow}>
        <Text style={[styles.photoText, photoMissing && { color: colors.danger }]}>
          {item.photos.length > 0 ? `${item.photos.length} ${item.photos.length === 1 ? 'foto' : 'fotos'}` : item.requires_photo ? 'Foto obrigatória' : 'Sem foto'}
        </Text>
        {canPhoto ? (
          <Pressable onPress={onPhoto} style={styles.photoButton} accessibilityRole="button" accessibilityLabel={`Foto de ${item.label}`}>
            <Ionicons name="camera-outline" size={18} color={colors.brandStrong} />
            <Text style={styles.photoButtonText}>Foto</Text>
          </Pressable>
        ) : null}
      </View>
      <PhotoStrip sources={photos} label={item.label} onRemove={canPhoto ? onRemovePhoto : undefined} />
    </Card>
  );
}

const styles = StyleSheet.create({
  progressBox: { backgroundColor: colors.sidebar, borderRadius: radius.xl, padding: space[4], gap: space[2], borderBottomWidth: 3, borderBottomColor: colors.accent },
  progressText: { fontFamily: fonts.semibold, fontSize: 16, color: colors.onBrand },
  track: { height: 8, borderRadius: radius.pill, backgroundColor: 'rgba(255,255,255,0.15)', overflow: 'hidden' },
  fill: { height: 8, borderRadius: radius.pill, backgroundColor: colors.accent },
  progressLine: { fontFamily: fonts.regular, fontSize: 13, color: colors.sidebarInk },
  filter: { flexDirection: 'row', gap: space[2], flexWrap: 'wrap' },
  itemLabel: { fontFamily: fonts.semibold, fontSize: 15, color: colors.text, marginBottom: space[2] },
  itemHead: { flexDirection: 'row', alignItems: 'flex-start', gap: space[2] },
  badge: { borderRadius: radius.pill, paddingHorizontal: space[2], paddingVertical: 3 },
  badgeText: { fontFamily: fonts.semibold, fontSize: 12, color: '#fff' },
  crew: { flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: space[2] },
  crewText: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted, flex: 1 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: space[2] },
  chip: { minHeight: 40, paddingHorizontal: space[3], borderRadius: radius.pill, borderWidth: 1, borderColor: colors.border, justifyContent: 'center', backgroundColor: colors.surface },
  chipText: { fontFamily: fonts.medium, fontSize: 14, color: colors.text },
  note: { fontFamily: fonts.regular, fontSize: 14, color: colors.muted, marginTop: space[2] },
  photoRow: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: space[2] },
  photoText: { fontFamily: fonts.regular, fontSize: 13, color: colors.muted },
  photoButton: { flexDirection: 'row', alignItems: 'center', gap: 6, minHeight: 40, paddingHorizontal: space[3], borderRadius: radius.pill, backgroundColor: colors.brandSoft },
  photoButtonText: { fontFamily: fonts.semibold, fontSize: 14, color: colors.brandStrong },
});
