import { useEffect, useMemo, useState } from 'react';
import { FlatList, Image, Modal, Pressable, RefreshControl, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { useColorScheme } from '@/components/useColorScheme';
import { SafeAreaView } from 'react-native-safe-area-context';
import Ionicons from '@expo/vector-icons/Ionicons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { searchProducts, type SkinSyntaxProduct } from '@/src/services/api';
import { palette } from '@/src/theme/tokens';
import { ProductCard } from './ProductCard';

const categories = ['Tất cả', 'Serum', 'Kem chống nắng', 'Sữa rửa mặt', 'Kem dưỡng'];
const prices = ['Mọi mức giá', 'Dưới 200.000 ₫', '200.000 – 500.000 ₫', 'Trên 500.000 ₫'];
const sorts = ['Phù hợp nhất', 'Giá tăng dần', 'Giá giảm dần'];

export function CatalogScreen({ home = false }: { home?: boolean }) {
  const router = useRouter();
  const params = useLocalSearchParams<{ q?: string }>();
  const colors = palette[useColorScheme() === 'dark' ? 'dark' : 'light'];
  const [query, setQuery] = useState(params.q ?? '');
  const [products, setProducts] = useState<SkinSyntaxProduct[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [reload, setReload] = useState(0);
  const [brand, setBrand] = useState('');
  const [price, setPrice] = useState(0);
  const [sort, setSort] = useState(0);
  const [sheet, setSheet] = useState(false);
  const [draft, setDraft] = useState({ brand: '', price: 0, sort: 0 });
  const trimmed = query.trim();
  useEffect(() => { if (typeof params.q === 'string') setQuery(params.q); }, [params.q]);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(trimmed.length !== 1); setError('');
    if (trimmed.length === 1) { setProducts([]); return; }
    const timer = setTimeout(async () => {
      try { const result = await searchProducts(trimmed, controller.signal); if (!controller.signal.aborted) setProducts([...new Map(result.map(item => [item.id, item])).values()]); }
      catch (cause) { if (!controller.signal.aborted) { setProducts([]); setError(cause instanceof Error ? cause.message : 'Không tải được sản phẩm.'); } }
      finally { if (!controller.signal.aborted) setLoading(false); }
    }, home ? 0 : 280);
    return () => { clearTimeout(timer); controller.abort(); };
  }, [home, reload, trimmed]);
  const brands = [...new Set(products.map(item => item.brand).filter(Boolean))];
  const shown = useMemo(() => {
    const filtered = products.filter(item => (!brand || item.brand === brand) && (!price || item.price !== null && (price === 1 ? item.price < 200000 : price === 2 ? item.price >= 200000 && item.price <= 500000 : item.price > 500000)));
    return sort ? filtered.sort((a, b) => a.price === null ? 1 : b.price === null ? -1 : (a.price - b.price) * (sort === 1 ? 1 : -1)) : filtered;
  }, [products, brand, price, sort]);
  const chooseCategory = (value: string) => {
    const q = value === 'Tất cả' ? '' : value;
    if (home) router.push({ pathname: '/explore', params: { q } });
    else { setQuery(q); setBrand(''); }
  };
  const text = { color: colors.text }; const muted = { color: colors.muted };
  return <SafeAreaView edges={['top', 'left', 'right']} style={[styles.screen, { backgroundColor: colors.background }]}>
    <FlatList data={loading ? [] : shown} numColumns={2} keyExtractor={item => item.id} columnWrapperStyle={styles.grid} keyboardShouldPersistTaps="handled" keyboardDismissMode="on-drag" contentContainerStyle={styles.content}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={() => setReload(n => n + 1)} tintColor={colors.brand} />}
      ListHeaderComponent={<View style={styles.header}>
        {home ? <View style={styles.row}>
          <Image source={require('../../assets/images/syna.png')} style={styles.logo} resizeMode="contain" />
          <View style={styles.grow}><Text accessibilityRole="header" style={[styles.brandTitle, text]}>SkinSyntaxVN</Text><Text style={[styles.caption, muted]}>Chăm da, hiểu làn da.</Text></View>
          <Pressable accessibilityRole="button" accessibilityLabel="Thông báo" onPress={() => router.push('/notifications' as never)} style={styles.icon}><Ionicons name="notifications-outline" size={22} color={colors.brand} /></Pressable>
          <Pressable accessibilityRole="button" accessibilityLabel="Tài khoản của bạn" onPress={() => router.push('/account')} style={[styles.icon, { backgroundColor: colors.surfaceTint }]}><Ionicons name="person-outline" size={21} color={colors.brand} /></Pressable>
        </View> : <View style={styles.row}><View style={styles.grow}><Text accessibilityRole="header" style={[styles.title, text]}>Khám phá</Text><Text style={[styles.caption, muted]}>Tìm điều làn da bạn cần.</Text></View><Pressable accessibilityRole="button" accessibilityLabel="Mở sản phẩm yêu thích" style={styles.icon} onPress={() => router.push('/favorites')}><Ionicons name="heart-outline" color={colors.brand} size={24} /></Pressable></View>}
        <View style={[styles.search, { backgroundColor: colors.surface, borderColor: colors.border }]}>
          <Ionicons name="search-outline" size={21} color={colors.muted} /><TextInput accessibilityLabel="Tìm sản phẩm hoặc thương hiệu" placeholder="Tìm sản phẩm, thương hiệu…" placeholderTextColor={colors.muted} style={[styles.input, text]} value={query} onChangeText={setQuery} returnKeyType="search" autoCorrect={false} onSubmitEditing={() => { if (home) router.push({ pathname: '/explore', params: { q: query } }); }} />
          {!!query && <Pressable accessibilityRole="button" accessibilityLabel="Xóa tìm kiếm" onPress={() => setQuery('')} style={styles.icon}><Ionicons name="close-circle" color={colors.muted} size={19} /></Pressable>}
        </View>
        {home && <View style={[styles.hero, { backgroundColor: colors.surfaceTint }]}><View style={styles.heroCopy}><Text style={[styles.heroTitle, text]}>Một làn da.{'\n'}Một cách chăm riêng.</Text><Text style={[styles.body, muted]}>Tìm sản phẩm và xây dựng routine cùng SYNA.</Text><Pressable accessibilityRole="button" onPress={() => router.push('/routine')} style={[styles.primary, { backgroundColor: colors.brandStrong }]}><Text style={styles.primaryText}>Hiểu làn da của bạn</Text><Ionicons name="arrow-forward" size={17} color="#FFF" /></Pressable></View><Image source={require('../../assets/images/syna.png')} style={styles.heroMascot} resizeMode="contain" /></View>}
        <View style={styles.row}><Text accessibilityRole="header" style={[styles.section, text, styles.grow]}>Danh mục chăm da</Text>{home && <Pressable accessibilityRole="button" onPress={() => router.push('/explore')} style={styles.textButton}><Text style={{ color: colors.brand, fontWeight: '700' }}>Xem tất cả</Text></Pressable>}</View>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>{categories.map((category, index) => { const active = index === 0 ? !trimmed : trimmed === category; return <Pressable key={category} accessibilityRole="button" accessibilityState={{ selected: active }} onPress={() => chooseCategory(category)} style={[styles.chip, { backgroundColor: active ? colors.brandStrong : colors.surface, borderColor: colors.border }]}><Text style={[styles.chipText, { color: active ? '#FFF' : colors.text }]}>{category}</Text></Pressable>; })}</ScrollView>
        <View style={styles.row}><View style={styles.grow}><Text accessibilityRole="header" style={[styles.section, text]}>{home ? 'Đang được quan tâm' : trimmed ? 'Kết quả tìm kiếm' : 'Sản phẩm gợi ý khám phá'}</Text><Text accessibilityLiveRegion="polite" style={[styles.caption, muted]}>{loading ? 'Đang tìm sản phẩm…' : `${shown.length} sản phẩm${home ? '' : ' trong kết quả đã tải'}`}</Text></View>{!home && <Pressable accessibilityRole="button" accessibilityLabel="Lọc và sắp xếp" onPress={() => { setDraft({ brand, price, sort }); setSheet(true); }} style={[styles.filter, { borderColor: colors.border }]}><Ionicons name="options-outline" color={colors.brand} size={20} /><Text style={{ color: colors.brand, fontWeight: '700' }}>Bộ lọc{brand || price || sort ? ' •' : ''}</Text></Pressable>}</View>
        {!home && (!!brand || price > 0 || sort > 0) && <View style={styles.row}><Text style={[styles.caption, muted, styles.grow]}>{[brand, price ? prices[price] : '', sort ? sorts[sort] : ''].filter(Boolean).join(' · ')}</Text><Pressable accessibilityRole="button" onPress={() => { setBrand(''); setPrice(0); setSort(0); }} style={styles.textButton}><Text style={{ color: colors.brand }}>Xóa lọc</Text></Pressable></View>}
      </View>}
      ListEmptyComponent={loading ? <View accessibilityLabel="Đang tải sản phẩm" style={styles.wrap}>{[0, 1, 2, 3].map(n => <View key={n} style={[styles.skeleton, { backgroundColor: colors.surfaceTint }]} />)}</View> : <View style={styles.empty}><Ionicons name={error ? 'cloud-offline-outline' : 'search-outline'} size={34} color={colors.brand} /><Text style={[styles.section, text]}>{error ? 'Chưa tải được sản phẩm' : 'Thử một lựa chọn khác'}</Text><Text style={[styles.body, muted, { textAlign: 'center' }]}>{error || (trimmed.length === 1 ? 'Nhập ít nhất 2 ký tự để tìm kiếm.' : 'Đổi từ khóa hoặc bỏ bớt bộ lọc để khám phá thêm.')}</Text><Pressable accessibilityRole="button" onPress={() => { if (error) setReload(n => n + 1); else { setQuery(''); setBrand(''); setPrice(0); } }} style={styles.textButton}><Text style={{ color: colors.brand, fontWeight: '700' }}>{error ? 'Thử lại' : 'Xem tất cả'}</Text></Pressable></View>}
      renderItem={({ item }) => <ProductCard layout="grid" product={item} colors={colors} onPress={() => router.push({ pathname: '/product/[id]' as never, params: { id: item.id } })} />}
      ListFooterComponent={home ? <View style={styles.footer}>
        {!!brands.length && <><Text accessibilityRole="header" style={[styles.section, text]}>Khám phá thương hiệu</Text><ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>{brands.map(value => <Pressable key={value} accessibilityRole="button" onPress={() => router.push({ pathname: '/explore', params: { q: value } })} style={[styles.brandChip, { borderColor: colors.border }]}><Text style={[styles.chipText, text]}>{value}</Text></Pressable>)}</ScrollView></>}
        <View style={[styles.syna, { backgroundColor: colors.surfaceTint }]}><Image source={require('../../assets/images/syna.png')} style={styles.synaImage} /><View style={styles.grow}><Text style={[styles.section, text]}>Có SYNA cùng bạn</Text><Text style={[styles.body, muted]}>Hỏi về thành phần, sản phẩm và cách sắp xếp routine.</Text><Pressable accessibilityRole="button" onPress={() => router.push('/assistant')} style={styles.textButton}><Text style={{ color: colors.brand, fontWeight: '800' }}>Bắt đầu trò chuyện →</Text></Pressable></View></View>
        <Pressable accessibilityRole="button" onPress={() => router.push('/livestream' as never)} style={[styles.live, { borderColor: colors.border }]}><Ionicons name="videocam-outline" size={23} color={colors.brand} /><View style={styles.grow}><Text style={[styles.chipText, text]}>Livestream SkinSyntax</Text><Text style={[styles.caption, muted]}>Thông tin và tình trạng tích hợp</Text></View><Ionicons name="chevron-forward" color={colors.muted} size={18} /></Pressable>
      </View> : <Text style={[styles.footnote, muted]}>Bạn đã xem hết kết quả hiện có. Bộ lọc giá và sắp xếp áp dụng trên kết quả đã tải; API hiện chưa hỗ trợ tải trang tiếp theo.</Text>}
    />
    <Modal visible={sheet} transparent animationType="slide" onRequestClose={() => setSheet(false)}><View style={styles.overlay}><Pressable accessibilityRole="button" accessibilityLabel="Đóng bộ lọc" style={StyleSheet.absoluteFill} onPress={() => setSheet(false)} /><SafeAreaView edges={['bottom']} style={[styles.sheet, { backgroundColor: colors.surface }]}><View style={styles.row}><Text accessibilityRole="header" style={[styles.section, text, styles.grow]}>Lọc và sắp xếp</Text><Pressable accessibilityRole="button" accessibilityLabel="Đóng bộ lọc" style={styles.icon} onPress={() => setSheet(false)}><Ionicons name="close" color={colors.text} size={23} /></Pressable></View><ScrollView contentContainerStyle={styles.sheetContent}>
      <Text style={[styles.body, muted]}>Áp dụng cho sản phẩm trong kết quả đã tải.</Text>{['Thương hiệu', 'Khoảng giá', 'Sắp xếp'].map((title, group) => <View key={title} style={{ gap: 10 }}><Text style={[styles.chipText, text]}>{title}</Text><View style={styles.wrap}>{(group === 0 ? ['Tất cả hãng', ...brands] : group === 1 ? prices : sorts).map((label, index) => { const active = group === 0 ? draft.brand === (index ? label : '') : group === 1 ? draft.price === index : draft.sort === index; return <Pressable key={label} accessibilityRole="button" accessibilityState={{ selected: active }} onPress={() => setDraft(current => ({ ...current, ...(group === 0 ? { brand: index ? label : '' } : group === 1 ? { price: index } : { sort: index }) }))} style={[styles.chip, { borderColor: active ? colors.brand : colors.border, backgroundColor: active ? colors.surfaceTint : colors.surface }]}><Text style={{ color: active ? colors.brand : colors.text }}>{label}</Text></Pressable>; })}</View></View>)}
    </ScrollView><Pressable accessibilityRole="button" onPress={() => { setBrand(draft.brand); setPrice(draft.price); setSort(draft.sort); setSheet(false); }} style={[styles.primary, { backgroundColor: colors.brandStrong }]}><Text style={styles.primaryText}>Áp dụng bộ lọc</Text></Pressable></SafeAreaView></View></Modal>
  </SafeAreaView>;
}

const styles = StyleSheet.create({ screen: { flex: 1 }, content: { width: '100%', maxWidth: 900, alignSelf: 'center', padding: 16, paddingBottom: 32 }, header: { gap: 16, marginBottom: 16 }, row: { flexDirection: 'row', alignItems: 'center', gap: 8 }, grow: { flex: 1, minWidth: 0 }, logo: { width: 40, height: 40 }, brandTitle: { fontSize: 19, fontWeight: '800' }, title: { fontSize: 28, fontWeight: '800' }, caption: { fontSize: 12, lineHeight: 18 }, icon: { width: 44, height: 44, borderRadius: 22, alignItems: 'center', justifyContent: 'center' }, search: { flexDirection: 'row', alignItems: 'center', gap: 10, borderWidth: 1, borderRadius: 14, paddingLeft: 14 }, input: { flex: 1, minWidth: 0, minHeight: 50, fontSize: 15 }, hero: { padding: 18, borderRadius: 16, flexDirection: 'row', alignItems: 'center' }, heroCopy: { flex: 1, minWidth: 0, gap: 12 }, heroTitle: { fontSize: 24, lineHeight: 31, fontWeight: '800' }, heroMascot: { width: '23%', maxWidth: 130, height: 110, marginLeft: 4 }, body: { fontSize: 14, lineHeight: 21 }, primary: { minHeight: 48, paddingHorizontal: 12, paddingVertical: 12, borderRadius: 14, flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'center', gap: 8 }, primaryText: { fontSize: 14, color: '#FFF', fontWeight: '700' }, section: { fontSize: 18, lineHeight: 25, fontWeight: '800' }, chips: { gap: 8 }, chip: { minHeight: 44, paddingHorizontal: 14, paddingVertical: 10, borderWidth: 1, borderRadius: 24, justifyContent: 'center' }, chipText: { fontSize: 13, fontWeight: '700' }, grid: { gap: 12, marginBottom: 12 }, filter: { flexDirection: 'row', alignItems: 'center', minHeight: 44, borderWidth: 1, paddingHorizontal: 12, gap: 6, borderRadius: 12 }, textButton: { minHeight: 44, justifyContent: 'center' }, footer: { gap: 16, paddingTop: 20 }, brandChip: { borderWidth: 1, minHeight: 52, paddingHorizontal: 20, borderRadius: 12, justifyContent: 'center' }, syna: { flexDirection: 'row', gap: 14, padding: 18, borderRadius: 16, alignItems: 'center' }, synaImage: { width: 58, height: 58 }, live: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 16, borderTopWidth: 1 }, footnote: { fontSize: 12, lineHeight: 19, textAlign: 'center', paddingVertical: 20 }, empty: { paddingVertical: 36, alignItems: 'center', gap: 12 }, skeleton: { width: '47%', height: 230, borderRadius: 16 }, overlay: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.35)' }, sheet: { maxHeight: '85%', borderTopLeftRadius: 22, borderTopRightRadius: 22, padding: 20, width: '100%', maxWidth: 680, alignSelf: 'center', gap: 12 }, sheetContent: { gap: 24, paddingBottom: 20 }, wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 } });
