import { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, Image, KeyboardAvoidingView, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import { SafeAreaView } from 'react-native-safe-area-context';
import Ionicons from '@expo/vector-icons/Ionicons';
import { Stack, useLocalSearchParams, useRouter } from 'expo-router';

import { askSyna, type SkinSyntaxProduct, type SynaTurn } from '@/src/services/api';
import { palette, radius, spacing } from '@/src/theme/tokens';
import { ProductCard } from '@/src/components/ProductCard';

type Message = { id: string; role: 'assistant' | 'user'; content: string; products?: SkinSyntaxProduct[]; conflicts?: string[]; pending?: boolean; failed?: boolean };

const suggestions = ['Routine cho da dầu mụn', 'Retinol dùng thế nào cho an toàn?', 'Gợi ý kem chống nắng'];

export default function AssistantScreen() {
  const params = useLocalSearchParams<{ prompt?: string }>();
  const router = useRouter();
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const list = useRef<FlatList<Message>>(null);
  const input = useRef<TextInput>(null);
  const mounted = useRef(true);
  const inFlight = useRef(false);
  const requestedPrompt = typeof params.prompt === 'string' ? params.prompt : '';
  const [messages, setMessages] = useState<Message[]>([{ id: 'welcome', role: 'assistant', content: 'Xin chào, mình là SYNA. Bạn có thể hỏi về thành phần, cách kết hợp hoạt chất, sản phẩm trong catalog hoặc nhờ gợi ý routine.' }]);
  const [draft, setDraft] = useState('');
  const [sending, setSending] = useState(false);
  const [conversationId, setConversationId] = useState<string | null>(null);
  const [error, setError] = useState('');

  const send = useCallback(async (raw: string) => {
    const content = raw.trim().slice(0, 800);
    if (!content || inFlight.current) return;
    inFlight.current = true;
    const userTurn: Message = { id: `${Date.now()}-user`, role: 'user', content };
    const pending: Message = { id: `${Date.now()}-pending`, role: 'assistant', content: '', pending: true };
    const before = messages;
    setMessages([...before, userTurn, pending]); setDraft(''); setError(''); setSending(true);
    requestAnimationFrame(() => list.current?.scrollToEnd({ animated: true }));

    const history: SynaTurn[] = before.filter(item => !item.pending && !item.failed).slice(-6).map(item => ({ role: item.role, content: item.content }));
    try {
      const reply = await askSyna(content, history, conversationId);
      if (!mounted.current) return;
      setConversationId(reply.conversationId);
      setMessages(current => [...current.filter(item => !item.pending), {
        id: `${Date.now()}-assistant`, role: 'assistant', content: reply.answer,
        products: reply.products, conflicts: reply.conflicts,
      }]);
    } catch (cause) {
      if (!mounted.current) return;
      const message = cause instanceof Error ? cause.message : 'SYNA chưa thể trả lời lúc này.';
      setError(message);
      setDraft(current => current || content);
      setMessages(current => current.filter(item => !item.pending).map(item => item.id === userTurn.id ? { ...item, failed: true } : item));
    } finally {
      inFlight.current = false;
      if (mounted.current) {
        setSending(false);
        requestAnimationFrame(() => list.current?.scrollToEnd({ animated: true }));
      }
    }
  }, [conversationId, messages]);

  useEffect(() => {
    // Navigation only prepares a draft. Sending always requires the Send button.
    if (requestedPrompt) setDraft(requestedPrompt.slice(0, 800));
  }, [requestedPrompt]);

  useEffect(() => {
    mounted.current = true;
    return () => { mounted.current = false; };
  }, []);

  const reset = () => {
    if (inFlight.current) return;
    setConversationId(null); setDraft(''); setError('');
    setMessages([{ id: `${Date.now()}-welcome`, role: 'assistant', content: 'Mình có thể giúp bạn đọc bảng thành phần, tìm sản phẩm và sắp xếp routine. Bạn muốn bắt đầu từ đâu?' }]);
  };

  const openProduct = (product: SkinSyntaxProduct) => {
    router.push({ pathname: '/product/[id]', params: {
      id: product.id, name: product.name, image: product.imageUrl,
      ...(product.price === null ? {} : { price: String(product.price) }),
    } });
  };
  const muted = { color: colors.muted };

  return (
    <KeyboardAvoidingView style={[styles.safe, { backgroundColor: colors.background }]} behavior={Platform.OS === 'ios' ? 'padding' : Platform.OS === 'android' ? 'height' : undefined}>
    <SafeAreaView style={styles.safe} edges={['top', 'left', 'right', 'bottom']}>
      <Stack.Screen options={{ headerShown: false }} />
      <View style={[styles.header, { borderBottomColor: colors.border }]}>
        <Pressable accessibilityRole="button" accessibilityLabel="Quay lại" onPress={() => { if (router.canGoBack()) router.back(); else router.replace('/(tabs)'); }} style={styles.newChat}><Ionicons name="arrow-back" size={23} color={colors.text} /></Pressable>
        <View style={styles.identity}>
          <Image source={require('../assets/images/syna.png')} style={styles.avatar} />
          <View><Text accessibilityRole="header" style={[styles.title, { color: colors.text }]}>SYNA</Text><Text style={[styles.online, { color: colors.secondary }]}>Tư vấn từ SkinSyntax</Text></View>
        </View>
        <Pressable accessibilityRole="button" accessibilityLabel="Bắt đầu hội thoại mới" accessibilityState={{ disabled: sending }} disabled={sending} onPress={reset} style={[styles.newChat, { opacity: sending ? 0.4 : 1 }]}><Ionicons name="create-outline" size={22} color={colors.brand} /></Pressable>
      </View>
      <View style={styles.flex}>
        <FlatList ref={list} data={messages} keyExtractor={item => item.id} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag" contentContainerStyle={styles.messageList}
          onContentSizeChange={() => list.current?.scrollToEnd({ animated: false })}
          renderItem={({ item }) => {
            const mine = item.role === 'user';
            return <View style={[styles.messageGroup, mine && styles.messageGroupMine]}>
              {!mine && <Text style={[styles.sender, muted]}>SYNA</Text>}
              <View style={[styles.bubble, { backgroundColor: mine ? colors.brandStrong : colors.surface, borderColor: colors.border }, mine && styles.userBubble]}>
                {item.pending ? <View style={styles.typing}><ActivityIndicator size="small" color={colors.brand} /><Text style={muted}>SYNA đang suy nghĩ…</Text></View>
                  : <Text selectable style={[styles.messageText, { color: mine ? '#FFFFFF' : colors.text }]}>{item.content}</Text>}
                {!!item.conflicts?.length && <View style={[styles.conflict, { backgroundColor: colors.warningSurface }]}><Ionicons name="warning-outline" color={colors.warning} size={17} /><Text style={{ color: colors.warning, flex: 1, lineHeight: 19 }}>{item.conflicts.join('\n')}</Text></View>}
              </View>
              {item.failed && <Pressable accessibilityRole="button" accessibilityLabel="Sửa câu hỏi và gửi lại" disabled={sending} onPress={() => { setDraft(item.content); input.current?.focus(); }} style={styles.failedMessage}><Ionicons name="refresh-outline" size={16} color={colors.warning} /><Text style={[styles.helper, { color: colors.warning }]}>Chưa nhận được phản hồi · Sửa và gửi lại</Text></Pressable>}
              {!!item.products?.length && <View style={styles.productList}>{item.products.map(product => <ProductCard key={product.id} product={product} colors={colors} onPress={() => openProduct(product)} />)}</View>}
            </View>;
          }}
          ListFooterComponent={messages.length === 1 ? <View style={styles.suggestions}><Text style={[styles.helper, muted]}>Chọn câu hỏi để soạn tin nhắn</Text>{suggestions.map(question => <Pressable key={question} accessibilityRole="button" accessibilityLabel={`Soạn câu hỏi: ${question}`} disabled={sending} onPress={() => { setDraft(question); input.current?.focus(); }} style={[styles.suggestion, { borderColor: colors.border, backgroundColor: colors.surface }]}><Text style={[styles.suggestionText, { color: colors.text }]}>{question}</Text><Ionicons name="create-outline" size={18} color={colors.brand} /></Pressable>)}</View> : null}
        />
        {!!error && <Text accessibilityLiveRegion="polite" style={[styles.error, { color: colors.warning }]}>{error}</Text>}
        <View style={[styles.composer, { backgroundColor: colors.surface, borderColor: colors.border }]}>
          <TextInput ref={input} accessibilityLabel="Tin nhắn cho SYNA" accessibilityHint="Bạn có thể sửa câu hỏi trước khi nhấn Gửi." multiline maxLength={800} value={draft} onChangeText={setDraft}
            placeholder="Hỏi SYNA về làn da của bạn…" placeholderTextColor={colors.muted} style={[styles.input, { color: colors.text }]}
            editable={!sending} submitBehavior="newline" textAlignVertical="top" />
          <Pressable accessibilityRole="button" accessibilityLabel="Gửi tin nhắn" accessibilityState={{ disabled: !draft.trim() || sending, busy: sending }} disabled={!draft.trim() || sending} onPress={() => { void send(draft); }} style={[styles.send, { backgroundColor: draft.trim() && !sending ? colors.brandStrong : colors.border }]}>
            {sending ? <ActivityIndicator size="small" color={colors.muted} /> : <Ionicons name="arrow-up" color={draft.trim() ? '#FFFFFF' : colors.muted} size={21} />}
          </Pressable>
        </View>
        <Text style={[styles.disclaimer, muted]}>Thông tin tham khảo; thử sản phẩm mới trên vùng da nhỏ trước khi dùng.</Text>
      </View>
    </SafeAreaView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1 }, flex: { flex: 1, width: '100%', maxWidth: 800, alignSelf: 'center' }, header: { minHeight: 66, width: '100%', maxWidth: 800, alignSelf: 'center', paddingHorizontal: spacing.sm, flexDirection: 'row', alignItems: 'center', gap: spacing.sm, borderBottomWidth: StyleSheet.hairlineWidth }, identity: { flex: 1, minWidth: 0, flexDirection: 'row', alignItems: 'center', gap: 10 }, avatar: { width: 42, height: 42, borderRadius: 21 }, title: { fontSize: 18, fontWeight: '800' }, online: { fontSize: 12, fontWeight: '600' }, newChat: { width: 48, height: 48, alignItems: 'center', justifyContent: 'center' },
  messageList: { padding: spacing.lg, paddingBottom: 22, gap: 16 }, messageGroup: { alignSelf: 'stretch', maxWidth: 680 }, messageGroupMine: { alignSelf: 'flex-end', maxWidth: '88%' }, sender: { fontSize: 11, fontWeight: '700', marginBottom: 4, marginLeft: 3 }, bubble: { borderWidth: 1, borderRadius: 17, borderTopLeftRadius: 5, padding: 13 }, userBubble: { borderTopLeftRadius: 17, borderTopRightRadius: 5 }, messageText: { fontSize: 15, lineHeight: 22 }, typing: { flexDirection: 'row', alignItems: 'center', gap: 9, minHeight: 25 }, conflict: { marginTop: 10, padding: 10, borderRadius: 10, flexDirection: 'row', gap: 7 }, productList: { marginTop: 8 }, failedMessage: { minHeight: 48, flexDirection: 'row', alignItems: 'center', justifyContent: 'flex-end', gap: spacing.sm },
  suggestions: { gap: 8, marginTop: spacing.lg }, helper: { fontSize: 12, fontWeight: '700', marginBottom: 2, flexShrink: 1 }, suggestion: { minHeight: 48, paddingHorizontal: 12, paddingVertical: spacing.sm, borderWidth: 1, borderRadius: radius.md, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 }, suggestionText: { flex: 1, fontSize: 14, lineHeight: 20 },
  composer: { marginHorizontal: 14, padding: 6, minHeight: 60, borderWidth: 1, borderRadius: radius.lg, flexDirection: 'row', alignItems: 'flex-end', gap: 7 }, input: { flex: 1, maxHeight: 128, minHeight: 48, paddingHorizontal: 10, paddingVertical: 12, fontSize: 15 }, send: { width: 48, height: 48, borderRadius: 24, alignItems: 'center', justifyContent: 'center' }, error: { marginHorizontal: 18, marginBottom: 6, fontSize: 13, lineHeight: 19 }, disclaimer: { textAlign: 'center', fontSize: 11, lineHeight: 16, paddingHorizontal: 16, paddingVertical: 8 },
});
