import React, { useEffect, useRef } from 'react';
import {
  Animated,
  Modal,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
  useWindowDimensions,
} from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import Icon from './Icon';
import { formatClock, initials, shortToken } from '../lib/format';
import { colors } from '../theme';

const STATUS = {
  valid: { label: 'Valid ticket', glyph: '✓', tone: colors.success, sub: 'Guest admitted' },
  duplicate: {
    label: 'Already checked in',
    glyph: '!',
    tone: colors.warning,
    sub: 'This pass was already used',
  },
  denied: { label: 'Entry denied', glyph: '✕', tone: colors.danger, sub: 'Not eligible for entry' },
  network: {
    label: 'No response',
    glyph: 'i',
    tone: colors.textMuted,
    sub: 'Verification could not complete',
  },
  expired: {
    label: 'Session expired',
    glyph: 'i',
    tone: colors.textMuted,
    sub: 'Your session has ended',
  },
};

const CARD_LABELS = {
  single: 'Single',
  double: 'Double',
  group: 'Group',
  vip: 'VIP',
};

const LIGHT = {
  card: colors.bgElevated,
  text: colors.text,
  muted: colors.textMuted,
  label: colors.textDim,
  border: colors.border,
  chip: colors.surfaceAlt,
  chipIcon: colors.textSecondary,
  primary: colors.accent,
  primaryText: colors.bg,
};

function cardTypeLabel(details) {
  if (!details || !details.cardType) return null;
  const label = CARD_LABELS[details.cardType] || String(details.cardType).replace(/_/g, ' ');
  if (details.attendees && details.cardType !== 'single') {
    return `${label} · ${details.attendees} ${details.attendees === 1 ? 'guest' : 'guests'}`;
  }
  return label;
}

function buildRows(result) {
  const details = result.details || null;
  const rows = [];

  if (details && details.phone) {
    rows.push({ icon: 'phone', label: 'Phone number', value: details.phone });
  }
  if (details && details.email) {
    rows.push({ icon: 'mail', label: 'Email address', value: details.email });
  }
  if (result.table !== null && result.table !== undefined) {
    rows.push({
      icon: 'pin',
      label: 'Seating',
      value: details && details.seat ? `Table ${result.table} · Seat ${details.seat}` : `Table ${result.table}`,
    });
  }

  const card = cardTypeLabel(details);
  if (card) rows.push({ icon: 'user', label: 'Pass type', value: card });

  const ticket = (details && details.ticketNumber) || result.token;
  if (ticket) rows.push({ icon: 'qr', label: 'Ticket number', value: shortToken(ticket, 16) });

  if (result.checkedInAt) {
    rows.push({
      icon: 'clock',
      label: result.variant === 'duplicate' ? 'First check-in' : 'Checked in',
      value: formatClock(result.checkedInAt),
    });
  }

  return rows;
}

export default function ConfirmationSheet({
  result,
  onDismiss,
  onScanNext,
  onVerifyAnother,
  onRetry,
}) {
  const { width, height } = useWindowDimensions();
  const insets = useSafeAreaInsets();
  const slide = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    if (!result) return;
    slide.setValue(0);
    Animated.timing(slide, {
      toValue: 1,
      duration: 220,
      useNativeDriver: true,
    }).start();
  }, [result, slide]);

  if (!result) return null;

  const meta = STATUS[result.variant] || STATUS.denied;
  const source = result.source || 'camera';
  const rows = buildRows(result);
  const hasGuest = Boolean(result.name || result.details);
  const title = hasGuest ? result.name || 'Guest' : meta.label;
  const sublabel = result.message || meta.sub;

  const primary =
    result.variant === 'expired'
      ? null
      : result.variant === 'network' && onRetry
        ? { label: 'Try again', onPress: onRetry }
        : source === 'manual'
          ? { label: 'Verify another', onPress: onVerifyAnother || onDismiss }
          : { label: 'Scan next ticket', onPress: onScanNext || onDismiss };

  return (
    <Modal
      visible
      transparent
      animationType="none"
      statusBarTranslucent
      presentationStyle="overFullScreen"
      onRequestClose={onDismiss}
    >
      <View style={[styles.root, { width, height }]}>
        <Animated.View style={[styles.backdropFade, { opacity: slide }]}>
          <Pressable
            onPress={onDismiss}
            style={styles.backdrop}
            accessibilityRole="button"
            accessibilityLabel="Dismiss confirmation"
          />
        </Animated.View>

        <Animated.View
          style={[
            styles.sheet,
            {
              maxHeight: height * 0.86,
              paddingBottom: 18 + insets.bottom,
              transform: [
                {
                  translateY: slide.interpolate({
                    inputRange: [0, 1],
                    outputRange: [56, 0],
                  }),
                },
              ],
            },
          ]}
          accessibilityViewIsModal
        >
          <View style={styles.grabber} />

          <View style={styles.head}>
            <Text style={styles.headTitle}>Guest information</Text>
            <Text style={[styles.headStatus, { color: meta.tone }]} numberOfLines={1}>
              {meta.label}
            </Text>
          </View>

          <ScrollView
            style={styles.body}
            contentContainerStyle={styles.bodyContent}
            showsVerticalScrollIndicator={false}
            bounces={false}
          >
            {hasGuest ? (
              <View style={styles.personCard}>
                <View style={styles.avatar}>
                  <Text style={styles.avatarText}>{result.name ? initials(result.name) : meta.glyph}</Text>
                </View>
                <View style={styles.personText}>
                  <Text style={styles.name} numberOfLines={2}>
                    {title}
                  </Text>
                  <Text style={styles.sublabel} numberOfLines={3}>
                    {sublabel}
                  </Text>
                </View>
                <View style={[styles.statusCircle, { borderColor: meta.tone }]}>
                  <Text style={[styles.statusGlyph, { color: meta.tone }]}>{meta.glyph}</Text>
                </View>
              </View>
            ) : (
              <View style={styles.personCard}>
                <View style={[styles.statusCircle, styles.statusCircleAlone, { borderColor: meta.tone }]}>
                  <Text style={[styles.statusGlyph, { color: meta.tone }]}>{meta.glyph}</Text>
                </View>
                <View style={styles.personText}>
                  <Text style={styles.name} numberOfLines={2}>
                    {title}
                  </Text>
                  <Text style={styles.sublabel} numberOfLines={3}>
                    {sublabel}
                  </Text>
                </View>
              </View>
            )}

            {rows.map((row) => (
              <View key={row.label} style={styles.row}>
                <View style={styles.rowIcon}>
                  <Icon name={row.icon} size={16} color={LIGHT.chipIcon} />
                </View>
                <View style={styles.rowText}>
                  <Text style={styles.rowLabel}>{row.label}</Text>
                  <Text style={styles.rowValue} numberOfLines={2}>
                    {row.value}
                  </Text>
                </View>
              </View>
            ))}
          </ScrollView>

          <View style={styles.actions}>
            <Pressable
              onPress={onDismiss}
              style={({ pressed }) => [styles.secondaryButton, pressed && styles.pressed]}
              accessibilityRole="button"
            >
              <Text style={styles.secondaryLabel}>Close</Text>
            </Pressable>
            {primary ? (
              <Pressable
                onPress={primary.onPress}
                style={({ pressed }) => [styles.primaryButton, pressed && styles.pressed]}
                accessibilityRole="button"
              >
                <Text style={styles.primaryLabel}>{primary.label}</Text>
              </Pressable>
            ) : null}
          </View>
        </Animated.View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  root: {
    justifyContent: 'flex-end',
    backgroundColor: 'transparent',
  },
  backdropFade: {
    ...StyleSheet.absoluteFillObject,
  },
  backdrop: {
    flex: 1,
    backgroundColor: 'rgba(2, 8, 5, 0.58)',
  },
  sheet: {
    backgroundColor: LIGHT.card,
    borderTopLeftRadius: 22,
    borderTopRightRadius: 22,
    borderWidth: 1,
    borderBottomWidth: 0,
    borderColor: LIGHT.border,
    paddingHorizontal: 16,
    paddingTop: 10,
    elevation: 24,
  },
  grabber: {
    alignSelf: 'center',
    width: 40,
    height: 4,
    borderRadius: 2,
    backgroundColor: colors.surfaceHover,
    marginBottom: 10,
  },
  head: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 12,
    paddingBottom: 12,
  },
  headTitle: {
    fontSize: 15,
    fontWeight: '700',
    color: LIGHT.text,
  },
  headStatus: {
    fontSize: 12,
    fontWeight: '700',
  },
  body: {
    flexGrow: 0,
  },
  bodyContent: {
    paddingBottom: 4,
  },
  personCard: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: LIGHT.border,
    padding: 12,
    marginBottom: 6,
  },
  avatar: {
    width: 44,
    height: 44,
    borderRadius: 22,
    backgroundColor: colors.accentSoft,
    borderWidth: 1,
    borderColor: colors.accent,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarText: {
    fontSize: 15,
    fontWeight: '800',
    color: colors.accentText,
  },
  personText: {
    flex: 1,
    minWidth: 0,
  },
  name: {
    fontSize: 15,
    fontWeight: '700',
    color: LIGHT.text,
    lineHeight: 20,
  },
  sublabel: {
    fontSize: 12,
    lineHeight: 16,
    color: LIGHT.muted,
    marginTop: 2,
  },
  statusCircle: {
    width: 26,
    height: 26,
    borderRadius: 13,
    borderWidth: 1.5,
    alignItems: 'center',
    justifyContent: 'center',
  },
  statusCircleAlone: {
    width: 40,
    height: 40,
    borderRadius: 20,
  },
  statusGlyph: {
    fontSize: 13,
    fontWeight: '900',
    lineHeight: 16,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    paddingVertical: 9,
    paddingHorizontal: 2,
  },
  rowIcon: {
    width: 34,
    height: 34,
    borderRadius: 17,
    backgroundColor: LIGHT.chip,
    alignItems: 'center',
    justifyContent: 'center',
  },
  rowText: {
    flex: 1,
    minWidth: 0,
  },
  rowLabel: {
    fontSize: 9.5,
    fontWeight: '600',
    letterSpacing: 1,
    textTransform: 'uppercase',
    color: LIGHT.label,
  },
  rowValue: {
    fontSize: 13.5,
    fontWeight: '700',
    color: LIGHT.text,
    marginTop: 2,
  },
  actions: {
    flexDirection: 'row',
    gap: 10,
    paddingTop: 14,
  },
  secondaryButton: {
    flex: 1,
    minHeight: 46,
    borderRadius: 11,
    borderWidth: 1,
    borderColor: colors.borderStrong,
    backgroundColor: colors.surfaceAlt,
    alignItems: 'center',
    justifyContent: 'center',
  },
  secondaryLabel: {
    fontSize: 13.5,
    fontWeight: '700',
    color: colors.textSecondary,
  },
  primaryButton: {
    flex: 1.35,
    minHeight: 46,
    borderRadius: 11,
    backgroundColor: LIGHT.primary,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 12,
  },
  primaryLabel: {
    fontSize: 13.5,
    fontWeight: '800',
    color: LIGHT.primaryText,
  },
  pressed: {
    opacity: 0.75,
  },
});
