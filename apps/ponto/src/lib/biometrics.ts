import * as LocalAuthentication from 'expo-local-authentication';
import { Platform } from 'react-native';

/**
 * Confere que é o dono do celular batendo o ponto: Face ID, digital ou a senha do aparelho. O app nunca vê o rosto nem
 * a digital, e nada disso vai para a Connect: o sistema só responde sim ou não (ADR 0697, LGPD).
 * Celular sem biometria nem senha cadastrada: segue sem a confirmação (o celular já é o ativado pelo gestor).
 */
export async function confirmOwner(): Promise<boolean> {
  if (Platform.OS === 'web') return true;
  try {
    const [hardware, level] = await Promise.all([LocalAuthentication.hasHardwareAsync(), LocalAuthentication.getEnrolledLevelAsync()]);
    if (!hardware && level === LocalAuthentication.SecurityLevel.NONE) return true;
    if (level === LocalAuthentication.SecurityLevel.NONE) return true;
    const result = await LocalAuthentication.authenticateAsync({
      promptMessage: 'Confirme que é você para bater o ponto',
      cancelLabel: 'Cancelar',
      fallbackLabel: 'Usar a senha do celular',
    });
    return result.success;
  } catch {
    return false;
  }
}
