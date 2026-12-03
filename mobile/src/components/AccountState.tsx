import { useState, type ReactNode } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import Ionicons from '@expo/vector-icons/Ionicons';
import { useRouter } from 'expo-router';

import { useMobileAuth } from '@/src/auth/MobileAuthProvider';
import { MobileApiError } from '@/src/services/mobileApi';
import { radius, spacing, type AppColors } from '@/src/theme/tokens';

type AccountStateProps = {
  colors: AppColors;
  title: string;
  message?: string;
  kind?: 'loading' | 'error' | 'empty' | 'guest';
  icon?: React.ComponentProps<typeof Ionicons>['name'];
  actionLabel?: string;
  onAction?: () => void;
  busy?: boolean;
};

export function AccountState({ colors, title, message, kind = 'empty', icon, actionLabel, onAction, busy = false }: AccountStateProps) {
  const loading = kind === 'loading';
  const foreground = kind === 'error' ? colors.warning : colors.brand;
  return <View style={[styles.state, { backgroundColor: kind === 'error' ? colors.warningSurface : colors.surface, borderColor: colors.border }]}>
    <View style={[styles.icon, { backgroundColor: kind === 'error' ? colors.surface : colors.surfaceTint }]}>
      {loading ? <ActivityIndicator color={colors.brand} accessibilityLabel={title} /> : <Ionicons name={icon ?? (kind === 'error' ? 'cloud-offline-outline' : kind === 'guest' ? 'person-outline' : 'leaf-outline')} size={26} color={foreground} />}
    </View>
    <Text accessibilityRole="header" accessibilityLiveRegion={kind === 'error' ? 'polite' : 'none'} style={[styles.title, { color: colors.text }]}>{title}</Text>
    {!!message && <Text style={[styles.message, { color: kind === 'error' ? colors.warning : colors.muted }]}>{message}</Text>}
    {!!onAction && !!actionLabel && <Pressable accessibilityRole="button" accessibilityLabel={actionLabel} accessibilityState={{ disabled: busy, busy }} disabled={busy} onPress={onAction}
      style={({ pressed }) => [styles.action, { backgroundColor: colors.brand, opacity: busy || pressed ? 0.7 : 1 }]}>
      {busy ? <ActivityIndicator color={colors.surface} /> : <Text style={[styles.actionText, { color: colors.surface }]}>{actionLabel}</Text>}
    </Pressable>}
  </View>;
}

/** Keeps account data behind the established auth session, including direct links. */
export function AccountAccess({ colors, children }: { colors: AppColors; children?: ReactNode }) {
  const { user, loading, error, refresh } = useMobileAuth();
  const router = useRouter();
  const [retrying, setRetrying] = useState(false);
  const [retryError, setRetryError] = useState('');

  const retry = async () => {
    if (retrying) return;
    setRetrying(true); setRetryError('');
    try { await refresh(); }
    catch (cause) {
      if (!(cause instanceof MobileApiError && cause.status === 401)) {
        setRetryError(cause instanceof Error ? cause.message : 'Không thể kiểm tra phiên. Vui lòng thử lại.');
      }
    } finally { setRetrying(false); }
  };

  if (!loading && user) return <>{children}</>;
  return <ScrollView contentContainerStyle={styles.access}>
    {loading ? <AccountState colors={colors} kind="loading" title="Đang kiểm tra phiên đăng nhập…" /> : <>
      <AccountState colors={colors} kind="guest" title="Đăng nhập để xem tài khoản" message="Xem và quản lý thông tin, đơn hàng và các mục đã lưu của bạn." actionLabel="Đăng nhập" onAction={() => router.push('/sign-in')} />
      {!!(retryError || error) && <Text accessibilityLiveRegion="polite" style={[styles.message, { color: colors.warning }]}>{retryError || error}</Text>}
      <Pressable accessibilityRole="button" accessibilityState={{ disabled: retrying, busy: retrying }} disabled={retrying} onPress={() => void retry()} style={({ pressed }) => [styles.retry, { opacity: pressed || retrying ? 0.7 : 1 }]}>
        {retrying && <ActivityIndicator color={colors.brand} />}
        <Text style={[styles.retryText, { color: colors.brand }]}>Kiểm tra lại phiên</Text>
      </Pressable>
    </>}
  </ScrollView>;
}

const styles = StyleSheet.create({
  access: { flexGrow: 1, width: '100%', maxWidth: 620, alignSelf: 'center', padding: spacing.lg, paddingBottom: spacing.xxl, justifyContent: 'center', gap: spacing.md },
  state: { alignItems: 'center', gap: spacing.md, padding: spacing.xl, borderWidth: 1, borderRadius: radius.md },
  icon: { width: 56, height: 56, borderRadius: radius.pill, alignItems: 'center', justifyContent: 'center' },
  title: { fontSize: 18, lineHeight: 25, fontWeight: '800', textAlign: 'center' },
  message: { fontSize: 14, lineHeight: 21, textAlign: 'center' },
  action: { minHeight: 48, width: '100%', alignItems: 'center', justifyContent: 'center', borderRadius: radius.md, paddingHorizontal: spacing.lg, paddingVertical: spacing.md },
  actionText: { fontSize: 14, lineHeight: 20, fontWeight: '800', textAlign: 'center' },
  retry: { minHeight: 48, flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'center', gap: spacing.sm, padding: spacing.sm },
  retryText: { fontSize: 14, lineHeight: 20, fontWeight: '700', textAlign: 'center', flexShrink: 1 },
});
