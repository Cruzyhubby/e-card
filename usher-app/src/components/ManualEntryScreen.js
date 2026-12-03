import React, { useState } from 'react';
import {
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';

import ConfirmationSheet from './ConfirmationSheet';
import Field from './Field';
import Icon from './Icon';
import PrimaryButton from './PrimaryButton';
import { Card, PageHead } from './ui';
import { colors, radius, spacing, typography } from '../theme';

export default function ManualEntryScreen({
  event,
  deviceId,
  busy,
  result,
  onBack,
  onVerify,
  onDismissResult,
  onRetry,
}) {
  const [code, setCode] = useState('');
  const canSubmit = Boolean(code.trim()) && !busy;

  const submit = () => {
    if (!canSubmit) return;
    const value = code.trim();
    setCode('');
    onVerify(value);
  };

  return (
    <KeyboardAvoidingView
      style={styles.root}
      behavior={Platform.OS === 'ios' ? 'padding' : undefined}
    >
      <ScrollView
        contentContainerStyle={styles.content}
        keyboardShouldPersistTaps="handled"
        keyboardDismissMode="on-drag"
        showsVerticalScrollIndicator={false}
      >
        <Pressable
          onPress={onBack}
          style={({ pressed }) => [styles.backPill, pressed && styles.pressed]}
          accessibilityRole="button"
          accessibilityLabel="Back to scan options"
          hitSlop={6}
        >
          <Text style={styles.backGlyph}>‹</Text>
          <Text style={styles.backLabel}>Back</Text>
        </Pressable>

        <PageHead
          kicker={`${event.title || 'Event'} · ${deviceId || 'Gate'}`}
          title="Manual entry"
        />

        <Text style={styles.lead}>
          Enter the ticket or card number printed on the guest&apos;s invitation to verify and admit them.
        </Text>

        <Card style={styles.card}>
          <View style={styles.cardHead}>
            <View style={styles.iconTile}>
              <Icon name="keyboard" size={24} color={colors.accentText} />
            </View>
            <View style={styles.cardHeadText}>
              <Text style={styles.cardTitle}>Ticket verification</Text>
              <Text style={styles.cardCopy}>Uses the same server validation as camera scans.</Text>
            </View>
          </View>

          <View style={styles.form}>
            <Field
              label="Ticket / card number"
              value={code}
              onChangeText={setCode}
              placeholder="e.g. 7K4M-92QD"
              icon="qr"
              autoCapitalize="characters"
              autoCorrect={false}
              autoComplete="off"
              editable={!busy}
              returnKeyType="go"
              onSubmitEditing={submit}
              style={styles.field}
            />

            <PrimaryButton
              label={busy ? 'Verifying ticket…' : 'Verify ticket'}
              onPress={submit}
              loading={busy}
              disabled={!canSubmit}
            />
          </View>
        </Card>

        <View style={styles.tip}>
          <Icon name="info" size={16} color={colors.accent} />
          <Text style={styles.tipText}>
            The full <Text style={styles.tipStrong}>/i/</Text> link from an e-card works too. Nothing is admitted
            twice.
          </Text>
        </View>
      </ScrollView>

      <ConfirmationSheet
        result={result}
        onDismiss={onDismissResult}
        onVerifyAnother={onDismissResult}
        onRetry={onRetry}
      />
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  root: {
    flex: 1,
  },
  content: {
    paddingHorizontal: spacing.lg,
    paddingTop: spacing.md,
    paddingBottom: spacing.xxl,
  },
  backPill: {
    alignSelf: 'flex-start',
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    minHeight: 34,
    paddingRight: 12,
    paddingLeft: 8,
    marginBottom: spacing.sm,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
  },
  backGlyph: {
    color: colors.textSecondary,
    fontSize: 24,
    lineHeight: 26,
    marginTop: -2,
  },
  backLabel: {
    ...typography.small,
    color: colors.textSecondary,
    fontSize: 12,
    fontWeight: '700',
  },
  lead: {
    ...typography.small,
    color: colors.textMuted,
    fontSize: 12.5,
    lineHeight: 19,
    marginTop: -6,
    marginBottom: spacing.lg,
  },
  card: {
    padding: spacing.lg,
  },
  cardHead: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
  },
  iconTile: {
    width: 50,
    height: 50,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: 'rgba(196, 154, 60, 0.4)',
    backgroundColor: colors.accentSoft,
    alignItems: 'center',
    justifyContent: 'center',
  },
  cardHeadText: {
    flex: 1,
    minWidth: 0,
  },
  cardTitle: {
    ...typography.heading,
    color: colors.text,
    fontSize: 16,
    fontWeight: '800',
  },
  cardCopy: {
    ...typography.small,
    color: colors.textMuted,
    fontSize: 11.5,
    lineHeight: 16,
    marginTop: 3,
  },
  form: {
    marginTop: spacing.lg,
  },
  field: {
    marginBottom: spacing.md,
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
  pressed: {
    opacity: 0.7,
  },
});