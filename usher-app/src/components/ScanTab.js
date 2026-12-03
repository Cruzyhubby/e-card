import React from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';

import Icon from './Icon';
import { PageHead, uiStyles } from './ui';
import { colors, radius, spacing, typography } from '../theme';

function MethodCard({ icon, title, copy, tag, onPress, highlighted = false }) {
  return (
    <Pressable
      onPress={onPress}
      style={({ pressed }) => [
        styles.methodCard,
        highlighted && styles.methodCardHighlighted,
        pressed && styles.methodCardPressed,
      ]}
      accessibilityRole="button"
      accessibilityLabel={`${title}. ${copy}`}
    >
      <View pointerEvents="none" style={styles.decor} />

      <View style={styles.cardTop}>
        <View style={[styles.iconTile, highlighted && styles.iconTileHighlighted]}>
          <Icon name={icon} size={25} color={colors.accentText} />
        </View>
        <Text style={styles.arrow}>↗</Text>
      </View>

      <Text style={styles.cardTitle}>{title}</Text>
      <Text style={styles.cardCopy}>{copy}</Text>
      <View style={styles.tag}>
        <Text style={styles.tagText}>{tag}</Text>
      </View>
    </Pressable>
  );
}

export default function ScanTab({ event, deviceId, onCamera, onManual }) {
  return (
    <ScrollView
      contentContainerStyle={styles.content}
      showsVerticalScrollIndicator={false}
    >
      <PageHead
        kicker={`${event.title || 'Event'} · ${deviceId || 'Gate'}`}
        title="Scan tickets"
      />

      <Text style={styles.lead}>Choose how you want to verify and admit a guest.</Text>

      <View style={styles.cards}>
        <MethodCard
          icon="qr"
          title="Camera scan"
          copy="Scan the guest's QR ticket with your camera for quick verification at the gate."
          tag="Fast check-in"
          onPress={onCamera}
          highlighted
        />
        <MethodCard
          icon="keyboard"
          title="Manual entry"
          copy="Type the ticket or card number from the invitation to verify a guest."
          tag="Ticket number"
          onPress={onManual}
        />
      </View>

      <View style={styles.tip}>
        <Icon name="info" size={16} color={colors.accent} />
        <Text style={styles.tipText}>
          <Text style={styles.tipStrong}>Before admitting a guest, </Text>
          confirm the name, card type and ticket number on the confirmation sheet.
        </Text>
      </View>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  content: {
    paddingHorizontal: spacing.lg,
    paddingTop: spacing.lg,
    paddingBottom: spacing.xxl,
  },
  lead: {
    ...typography.body,
    color: colors.textMuted,
    fontSize: 13,
    lineHeight: 19,
    marginTop: -4,
    marginBottom: spacing.lg,
  },
  cards: {
    gap: 14,
  },
  methodCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.xl,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 20,
    overflow: 'hidden',
  },
  methodCardHighlighted: {
    borderColor: 'rgba(196, 154, 60, 0.45)',
    backgroundColor: '#101E17',
  },
  methodCardPressed: {
    opacity: 0.85,
    transform: [{ translateY: 1 }],
  },
  decor: {
    position: 'absolute',
    top: -58,
    right: -58,
    width: 150,
    height: 150,
    borderRadius: 75,
    backgroundColor: 'rgba(196, 154, 60, 0.07)',
  },
  cardTop: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  iconTile: {
    width: 54,
    height: 54,
    borderRadius: 17,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surfaceAlt,
    alignItems: 'center',
    justifyContent: 'center',
  },
  iconTileHighlighted: {
    borderColor: 'rgba(196, 154, 60, 0.4)',
    backgroundColor: colors.accentSoft,
  },
  arrow: {
    color: colors.accent,
    fontSize: 22,
    lineHeight: 26,
    fontWeight: '600',
  },
  cardTitle: {
    ...typography.heading,
    color: colors.text,
    fontSize: 18,
    fontWeight: '800',
    marginTop: 16,
  },
  cardCopy: {
    ...typography.small,
    color: colors.textMuted,
    fontSize: 12.5,
    lineHeight: 19,
    marginTop: 6,
    maxWidth: 280,
  },
  tag: {
    alignSelf: 'flex-start',
    marginTop: 14,
    paddingHorizontal: 9,
    paddingVertical: 6,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: 'rgba(196, 154, 60, 0.35)',
    backgroundColor: 'rgba(196, 154, 60, 0.12)',
  },
  tagText: {
    ...typography.micro,
    color: colors.accentText,
    fontSize: 9.5,
    fontWeight: '800',
    letterSpacing: 0.9,
    textTransform: 'uppercase',
  },
  tip: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: 10,
    marginTop: spacing.lg,
    padding: 14,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surfaceMuted,
  },
  tipText: {
    ...typography.small,
    flex: 1,
    color: colors.textMuted,
    fontSize: 11.5,
    lineHeight: 17,
  },
  tipStrong: {
    color: colors.textSecondary,
    fontWeight: '700',
  },
});