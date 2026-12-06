import { useLocalSearchParams } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { ApiError } from '../src/api/client';
import type { Pet, Vehicle } from '../src/api/resident';
import { useAuth } from '../src/auth/AuthContext';
import { useResource } from '../src/lib/useResource';
import { space } from '../src/theme';
import { CheckRow } from '../src/ui/CheckRow';
import { dialog } from '../src/ui/Dialog';
import { Body, Button, Card, CardTitle, Choice, Empty, ErrorBox, Field, Loading, Screen, SectionTitle } from '../src/ui/kit';

type Option = { value: string; label: string };
const KINDS: Option[] = [
  { value: 'carro', label: 'Carro' },
  { value: 'moto', label: 'Moto' },
  { value: 'utilitario', label: 'Utilitário' },
  { value: 'outro', label: 'Outro' },
];
const SPECIES: Option[] = [
  { value: 'cao', label: 'Cão' },
  { value: 'gato', label: 'Gato' },
  { value: 'ave', label: 'Ave' },
  { value: 'outro', label: 'Outro' },
];
const SIZES: Option[] = [
  { value: 'pequeno', label: 'Pequeno' },
  { value: 'medio', label: 'Médio' },
  { value: 'grande', label: 'Grande' },
];
const label = (list: Option[], value: string | null) => (value ? (list.find((o) => o.value === value)?.label ?? value) : null);

/**
 * Veículos e pets da unidade (ADR 0775): proprietário, inquilino e morador cadastram e tiram; o servidor confere quem
 * pode e valida a placa (mesmo cadastro do ERP). A vaga continua com a administração. ?secao=pets abre com os pets em cima.
 */
export default function PetsEVeiculos() {
  const { api, residentId } = useAuth();
  const { secao } = useLocalSearchParams<{ secao?: string }>();
  const petsFirst = secao === 'pets';
  const res = useResource(() => api.petsVehicles(), [residentId]);
  const [form, setForm] = useState<'vehicle' | 'pet' | null>(null);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [plate, setPlate] = useState('');
  const [kind, setKind] = useState('carro');
  const [model, setModel] = useState('');
  const [color, setColor] = useState('');
  const [petName, setPetName] = useState('');
  const [species, setSpecies] = useState('cao');
  const [size, setSize] = useState<string | null>(null);
  const [breed, setBreed] = useState('');
  const [vaccinated, setVaccinated] = useState(false);
  const canManage = res.data?.can_manage === true;

  function toggle(next: 'vehicle' | 'pet') {
    setErrors({});
    setForm(form === next ? null : next);
  }

  function failed(err: unknown) {
    if (err instanceof ApiError) {
      setErrors(err.fields);
      void dialog.notice({ title: 'Não deu para cadastrar', message: Object.values(err.fields)[0] ?? err.message, tone: 'error' });
    }
  }

  async function saveVehicle() {
    if (plate.trim() === '') {
      setErrors({ plate: 'Informe a placa.' });
      return;
    }
    setErrors({});
    setBusy(true);
    try {
      const car = await api.addVehicle({ plate: plate.trim(), kind, model: model.trim() || undefined, color: color.trim() || undefined });
      dialog.toast(`Veículo ${car.plate} cadastrado`);
      setPlate('');
      setModel('');
      setColor('');
      setForm(null);
      await res.reload();
    } catch (err) {
      failed(err);
    } finally {
      setBusy(false);
    }
  }

  async function savePet() {
    if (petName.trim() === '') {
      setErrors({ name: 'Informe o nome do pet.' });
      return;
    }
    setErrors({});
    setBusy(true);
    try {
      const pet = await api.addPet({ name: petName.trim(), species, size: size ?? undefined, breed: breed.trim() || undefined, vaccinated });
      dialog.toast(`${pet.name} cadastrado`);
      setPetName('');
      setBreed('');
      setSize(null);
      setVaccinated(false);
      setForm(null);
      await res.reload();
    } catch (err) {
      failed(err);
    } finally {
      setBusy(false);
    }
  }

  async function remove(type: 'vehicle' | 'pet', id: number, what: string) {
    const ok = await dialog.confirm({
      title: `Tirar ${what} da unidade?`,
      message: 'A portaria e a administração deixam de ver este cadastro.',
      undo: false,
      undoText: 'Para voltar, cadastre de novo.',
      confirm: 'Tirar',
      icon: 'trash',
    });
    if (!ok) return;
    try {
      if (type === 'vehicle') await api.removeVehicle(id);
      else await api.removePet(id);
      dialog.toast('Retirado da unidade');
      await res.reload();
    } catch (err) {
      await dialog.notice({ title: 'Não deu para tirar', message: err instanceof ApiError ? err.message : 'Tente de novo em instantes.', tone: 'error' });
    }
  }

  const vehicles: Vehicle[] = res.data?.vehicles ?? [];
  const pets: Pet[] = res.data?.pets ?? [];

  const vehiclesBlock = (
    <>
      <SectionTitle>Veículos</SectionTitle>
      {canManage ? <Button title={form === 'vehicle' ? 'Fechar' : 'Cadastrar veículo'} variant="secondary" onPress={() => toggle('vehicle')} /> : null}
      {form === 'vehicle' ? (
        <Card>
          <View style={{ gap: space[3] }}>
            <Field
              label="Placa"
              value={plate}
              onChangeText={(t) => setPlate(t.toUpperCase())}
              autoCapitalize="characters"
              autoCorrect={false}
              maxLength={8}
              placeholder="ABC1D23"
              error={errors.plate}
            />
            <Choice label="Tipo" options={KINDS} value={kind} onChange={setKind} />
            <Field label="Marca e modelo (opcional)" value={model} onChangeText={setModel} maxLength={80} error={errors.model} />
            <Field label="Cor (opcional)" value={color} onChangeText={setColor} maxLength={30} error={errors.color} />
            <Body muted>A portaria e a administração veem o veículo. A vaga é definida pela administração.</Body>
            <Button title="Cadastrar veículo" onPress={saveVehicle} busy={busy} />
          </View>
        </Card>
      ) : null}
      {vehicles.length === 0 ? <Empty text="Nenhum veículo cadastrado." /> : null}
      {vehicles.map((v) => (
        <Card key={`v${v.id}`}>
          <CardTitle>{v.plate}</CardTitle>
          <Body muted>{[v.kind_label ?? label(KINDS, v.kind), v.model, v.color, v.parking_spot ? `vaga ${v.parking_spot}` : null].filter(Boolean).join(' · ') || '—'}</Body>
          {canManage ? <Button title="Tirar da unidade" variant="danger" onPress={() => remove('vehicle', v.id, `o veículo ${v.plate}`)} /> : null}
        </Card>
      ))}
    </>
  );

  const petsBlock = (
    <>
      <SectionTitle>Pets</SectionTitle>
      {canManage ? <Button title={form === 'pet' ? 'Fechar' : 'Cadastrar pet'} variant="secondary" onPress={() => toggle('pet')} /> : null}
      {form === 'pet' ? (
        <Card>
          <View style={{ gap: space[3] }}>
            <Field label="Nome" value={petName} onChangeText={setPetName} maxLength={80} error={errors.name} />
            <Choice label="Espécie" options={SPECIES} value={species} onChange={setSpecies} />
            <Choice label="Porte (opcional)" options={SIZES} value={size} onChange={(v) => setSize(v === size ? null : v)} />
            <Field label="Raça (opcional)" value={breed} onChangeText={setBreed} maxLength={80} error={errors.breed} />
            <CheckRow label="Vacinação em dia" checked={vaccinated} onChange={setVaccinated} />
            <Button title="Cadastrar pet" onPress={savePet} busy={busy} />
          </View>
        </Card>
      ) : null}
      {pets.length === 0 ? <Empty text="Nenhum pet cadastrado." /> : null}
      {pets.map((p) => (
        <Card key={`p${p.id}`}>
          <CardTitle>{p.name}</CardTitle>
          <Body muted>
            {[p.species_label ?? label(SPECIES, p.species), p.breed, label(SIZES, p.size), p.vaccinated ? 'vacinado' : 'vacina pendente'].filter(Boolean).join(' · ')}
          </Body>
          {canManage ? <Button title="Tirar da unidade" variant="danger" onPress={() => remove('pet', p.id, p.name)} /> : null}
        </Card>
      ))}
    </>
  );

  return (
    <Screen title={petsFirst ? 'Pets e veículos' : 'Veículos e pets'} back refreshing={res.refreshing} onRefresh={res.reload}>
      {res.loading ? <Loading /> : null}
      {res.error ? <ErrorBox error={res.error} onRetry={res.reload} /> : null}
      {res.data ? (
        <>
          {!canManage ? <Body muted>Veículos e pets são cadastrados pelo proprietário, pelo inquilino ou pelo morador.</Body> : null}
          {petsFirst ? petsBlock : vehiclesBlock}
          {petsFirst ? vehiclesBlock : petsBlock}
        </>
      ) : null}
    </Screen>
  );
}
