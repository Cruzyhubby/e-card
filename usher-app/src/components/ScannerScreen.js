import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Animated,
  Pressable,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { CameraView } from 'expo-camera';
import { SafeAreaView } from 'react-native-safe-area-context';

import ConfirmationSheet from './ConfirmationSheet';
import Icon from './Icon';
import { colors, radius, spacing, typography } from '../theme';

const SCANNER_SETTINGS = { barcodeTypes: ['qr'] };

function Reticle({ size }) {
  const sweep = useRef(new Animated.Value(0)).current;

  useEffect(() => {
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(sweep, { toValue: 1, duration: 1900, useNativeDriver: true }),
        Animated.timing(sweep, { toValue: 0, duration: 1900, useNativeDriver: true }),
      ])
    );
    loop.start();
    return () => loop.stop();
  }, [sweep]);

  const travel = size / 2 - 22;

  return (
    <View style={[styles.reticle, { width: size, height: size }]}>
      <View style={[styles.corner, styles.cornerTl]} />
      <View style={[styles.corner, styles.cornerTr]} />
      <View style={[styles.corner, styles.cornerBl]} />
      <View style={[styles.corner, styles.cornerBr]} />
      <Animated.View
        style={[
          styles.scanLine,
          {
            transform: [
              {
                translateY: sweep.interpolate({
                  inputRange: [0, 1],
                  outputRange: [-travel, travel],
                }),
              },
            ],
          },
        ]}
      />
    </View>
  );
}

export default function ScannerScreen({
  permission,
  torch,
  facing = 'back',
  busy,
  paused,
  result,
  onBarcodeScanned,
  onToggleTorch,
  onFlip,
  onRequestPermission,
  onOpenSettings,
  onBack,
  onDismissResult,
  onScanNext,
  onRetry,
}) {
  const [frame, setFrame] = useState({ width: 0, height: 0 });
  const [cameraError, setCameraError] = useState(null);
  const size =
    frame.width > 0
      ? Math.round(Math.min(frame.width * 0.72, frame.height * 0.4, 320))
      : 0;
  const top = Math.max(0, Math.round((frame.height - size) / 2));
  const left = Math.max(0, Math.round((frame.width - size) / 2));

  const granted = Boolean(permission && permission.granted);

  return (
    <View
      style={styles.root}
      onLayout={(event) => {
        const { width, height } = event.nativeEvent.layout;
        setFrame((previous) =>
          previous.width === width && previous.height === height
            ? previous
            : { width, height }
        );
      }}
    >
      {granted ? (
        <CameraView
          style={StyleSheet.absoluteFill}
          facing={facing}
          enableTorch={torch}
          barcodeScannerSettings={SCANNER_SETTINGS}
          onBarcodeScanned={paused || result ? undefined : onBarcodeScanned}
          onCameraReady={() => setCameraError(null)}
          onMountError={(event) =>
            setCameraError((event && event.message) || 'Camera failed to start on this device.')
          }
        />
      ) : (
        <View style={[StyleSheet.absoluteFill, styles.darkBackdrop]} />
      )}

      {granted && size > 0 ? (
        <View
          pointerEvents="none"
          style={[styles.frameLayer, { width: frame.width, height: frame.height }]}
        >
          <View style={[styles.shade, { top: 0, left: 0, right: 0, height: top }]} />
          <View
            style={[styles.shade, { top: top + size, left: 0, right: 0, bottom: 0 }]}
          />
          <View style={[styles.shade, { top, left: 0, width: left, height: size }]} />
          <View
            style={[styles.shade, { top, left: left + size, right: 0, height: size }]}
          />
          <View style={{ position: 'absolute', top, left }}>
            <Reticle size={size} />
          </View>
          <Text style={[styles.instruction, { top: top + size + 18, left: 0, right: 0 }]}>
            Align the guest QR inside the frame
          </Text>
        </View>
      ) : null}

      <SafeAreaView edges={['top', 'left', 'right']} style={styles.headerSafe} pointerEvents="box-none">
        <View style={styles.header}>
          <Pressable
            onPress={onBack}
            style={({ pressed }) => [styles.backButton, pressed && styles.pressed]}
            accessibilityRole="button"
            accessibilityLabel="Back to scan options"
            hitSlop={8}
          >
            <Text style={styles.backGlyph}>‹</Text>
          </Pressable>

          <View style={styles.headerText}>
            <Text style={styles.headerTitle}>Camera scan</Text>
            <Text style={styles.headerSub}>Ticket QR verification</Text>
          </View>

          <View style={styles.livePill}>
            <View style={styles.liveDot} />
            <Text style={styles.liveText}>Live</Text>
          </View>
        </View>
      </SafeAreaView>

      {busy ? (
        <View style={styles.busyPill}>
          <ActivityIndicator size="small" color={colors.white} />
          <Text style={styles.busyText}>Verifying ticket…</Text>
        </View>
      ) : null}

      {cameraError ? (
        <View style={styles.cameraErrorPill}>
          <Text style={styles.cameraErrorText}>
            Camera failed to start: {cameraError}. Go back and reopen the scanner.
          </Text>
        </View>
      ) : null}

      {!permission ? (
        <View style={styles.permissionPanel}>
          <ActivityIndicator color={colors.accent} />
          <Text style={styles.permissionTitle}>Preparing camera…</Text>
        </View>
      ) : null}

      {permission && !granted ? (
        <View style={styles.permissionPanel}>
          <View style={styles.permissionIcon}>
            <Icon name="camera" size={30} color={colors.accentText} />
          </View>
          <Text style={styles.permissionTitle}>Camera access needed</Text>
          <Text style={styles.permissionCopy}>
            Fahari Gate scans guest QR codes with the camera. Video never leaves this device.
          </Text>
          <Pressable
            onPress={permission.canAskAgain ? onRequestPermission : onOpenSettings}
            style={({ pressed }) => [styles.permissionButton, pressed && styles.pressed]}
            accessibilityRole="button"
          >
            <Text style={styles.permissionButtonText}>
              {permission.canAskAgain ? 'Allow camera' : 'Open settings'}
            </Text>
          </Pressable>
          <Pressable
            onPress={onBack}
            style={({ pressed }) => [styles.permissionGhost, pressed && styles.pressed]}
            accessibilityRole="button"
          >
            <Text style={styles.permissionGhostText}>Use manual entry instead</Text>
          </Pressable>
        </View>
      ) : null}

      {granted ? (
        <SafeAreaView edges={['bottom']} style={styles.controlsSafe} pointerEvents="box-none">
          <View style={styles.controls}>
            <Pressable
              onPress={onToggleTorch}
              style={({ pressed }) => [
                styles.roundButton,
                torch && styles.roundButtonLit,
                pressed && styles.pressed,
              ]}
              accessibilityRole="button"
              accessibilityLabel={torch ? 'Turn flashlight off' : 'Turn flashlight on'}
            >
              <Icon name="bolt" size={20} color={torch ? colors.bg : colors.white} />
            </Pressable>

            <View style={styles.scanStatus}>
              <View style={styles.scanRing}>
                <Icon name="scan" size={26} color={colors.accentText} />
              </View>
              <Text style={styles.scanStatusText}>Scanning for tickets</Text>
            </View>

            <Pressable
              onPress={onFlip}
              style={({ pressed }) => [styles.roundButton, pressed && styles.pressed]}
              accessibilityRole="button"
              accessibilityLabel="Switch camera"
            >
              <Icon name="camera" size={20} color={colors.white} />
            </Pressable>
          </View>
        </SafeAreaView>
      ) : null}

      <ConfirmationSheet
        result={result}
        onDismiss={onDismissResult}
        onScanNext={onScanNext}
        onRetry={onRetry}
      />
    </View>
  );
}

const CORNER = 38;
const CORNER_WIDTH = 4;

const styles = StyleSheet.create({
  root: {
    flex: 1,
    backgroundColor: '#020705',
  },
  darkBackdrop: {
    backgroundColor: '#050B08',
  },
  frameLayer: {
    ...StyleSheet.absoluteFillObject,
  },
  shade: {
    position: 'absolute',
    backgroundColor: 'rgba(3, 9, 6, 0.55)',
  },
  reticle: {
    borderRadius: 26,
    alignItems: 'center',
    justifyContent: 'center',
    overflow: 'hidden',
  },
  corner: {
    position: 'absolute',
    width: CORNER,
    height: CORNER,
    borderColor: colors.accentText,
  },
  cornerTl: {
    top: 0,
    left: 0,
    borderTopWidth: CORNER_WIDTH,
    borderLeftWidth: CORNER_WIDTH,
    borderTopLeftRadius: 20,
  },
  cornerTr: {
    top: 0,
    right: 0,
    borderTopWidth: CORNER_WIDTH,
    borderRightWidth: CORNER_WIDTH,
    borderTopRightRadius: 20,
  },
  cornerBl: {
    bottom: 0,
    left: 0,
    borderBottomWidth: CORNER_WIDTH,
    borderLeftWidth: CORNER_WIDTH,
    borderBottomLeftRadius: 20,
  },
  cornerBr: {
    bottom: 0,
    right: 0,
    borderBottomWidth: CORNER_WIDTH,
    borderRightWidth: CORNER_WIDTH,
    borderBottomRightRadius: 20,
  },
  scanLine: {
    position: 'absolute',
    left: 20,
    right: 20,
    height: 2,
    borderRadius: 1,
    backgroundColor: colors.accentText,
    shadowColor: colors.accent,
    shadowOpacity: 0.9,
    shadowRadius: 10,
    shadowOffset: { width: 0, height: 0 },
    elevation: 4,
  },
  instruction: {
    ...typography.small,
    position: 'absolute',
    color: '#E7EFE9',
    fontSize: 12,
    fontWeight: '600',
    textAlign: 'center',
    paddingHorizontal: 32,
  },
  headerSafe: {
    position: 'absolute',
    top: 0,
    left: 0,
    right: 0,
  },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    paddingHorizontal: spacing.lg,
    paddingTop: 8,
    paddingBottom: 12,
    backgroundColor: 'rgba(3, 9, 6, 0.45)',
  },
  backButton: {
    width: 44,
    height: 44,
    borderRadius: 15,
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.22)',
    backgroundColor: 'rgba(7, 17, 12, 0.72)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  backGlyph: {
    color: colors.white,
    fontSize: 30,
    lineHeight: 32,
    marginTop: -3,
    fontWeight: '500',
  },
  headerText: {
    flex: 1,
    minWidth: 0,
  },
  headerTitle: {
    ...typography.heading,
    color: colors.white,
    fontSize: 15,
    fontWeight: '800',
  },
  headerSub: {
    ...typography.small,
    color: 'rgba(231, 239, 233, 0.72)',
    fontSize: 10,
    marginTop: 2,
  },
  livePill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
    paddingHorizontal: 10,
    minHeight: 30,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: 'rgba(79, 163, 122, 0.55)',
    backgroundColor: 'rgba(10, 38, 24, 0.72)',
  },
  liveDot: {
    width: 6,
    height: 6,
    borderRadius: 3,
    backgroundColor: '#74E6A2',
  },
  liveText: {
    ...typography.small,
    color: '#8FE9B4',
    fontSize: 10,
    fontWeight: '700',
  },
  busyPill: {
    position: 'absolute',
    top: 96,
    alignSelf: 'center',
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    paddingHorizontal: 14,
    paddingVertical: 9,
    borderRadius: radius.pill,
    backgroundColor: 'rgba(4, 10, 7, 0.85)',
    borderWidth: 1,
    borderColor: colors.borderStrong,
  },
  busyText: {
    ...typography.small,
    color: colors.white,
    fontSize: 11.5,
    fontWeight: '600',
  },
  cameraErrorPill: {
    position: 'absolute',
    top: 96,
    left: 24,
    right: 24,
    paddingHorizontal: 14,
    paddingVertical: 10,
    borderRadius: radius.md,
    backgroundColor: 'rgba(38, 8, 8, 0.92)',
    borderWidth: 1,
    borderColor: 'rgba(224, 101, 91, 0.6)',
  },
  cameraErrorText: {
    ...typography.small,
    color: '#F6D7D3',
    fontSize: 11.5,
    lineHeight: 16,
    textAlign: 'center',
    fontWeight: '600',
  },
  permissionPanel: {
    ...StyleSheet.absoluteFillObject,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 36,
  },
  permissionIcon: {
    width: 62,
    height: 62,
    borderRadius: 19,
    borderWidth: 1,
    borderColor: colors.accent,
    backgroundColor: colors.accentSoft,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: spacing.lg,
  },
  permissionTitle: {
    ...typography.heading,
    color: colors.white,
    fontSize: 16,
    textAlign: 'center',
    marginTop: spacing.sm,
  },
  permissionCopy: {
    ...typography.small,
    color: 'rgba(231, 239, 233, 0.72)',
    fontSize: 12,
    lineHeight: 18,
    textAlign: 'center',
    marginTop: 6,
    marginBottom: spacing.lg,
  },
  permissionButton: {
    minHeight: 46,
    minWidth: 180,
    borderRadius: radius.md,
    backgroundColor: colors.accent,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: spacing.lg,
  },
  permissionButtonText: {
    ...typography.body,
    color: colors.bg,
    fontSize: 13,
    fontWeight: '800',
  },
  permissionGhost: {
    minHeight: 42,
    marginTop: spacing.sm,
    paddingHorizontal: spacing.lg,
    alignItems: 'center',
    justifyContent: 'center',
  },
  permissionGhostText: {
    ...typography.small,
    color: colors.accentText,
    fontSize: 12,
    fontWeight: '700',
  },
  controlsSafe: {
    position: 'absolute',
    left: 0,
    right: 0,
    bottom: 0,
  },
  controls: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: 26,
    paddingTop: 18,
    paddingBottom: 14,
    backgroundColor: 'rgba(3, 9, 6, 0.5)',
  },
  roundButton: {
    width: 52,
    height: 52,
    borderRadius: 26,
    borderWidth: 1,
    borderColor: 'rgba(255, 255, 255, 0.24)',
    backgroundColor: 'rgba(7, 17, 12, 0.72)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  roundButtonLit: {
    backgroundColor: colors.accent,
    borderColor: colors.accent,
  },
  scanStatus: {
    alignItems: 'center',
    gap: 8,
    flex: 1,
  },
  scanRing: {
    width: 66,
    height: 66,
    borderRadius: 33,
    borderWidth: 3,
    borderColor: colors.accent,
    backgroundColor: 'rgba(196, 154, 60, 0.16)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  scanStatusText: {
    ...typography.small,
    color: 'rgba(231, 239, 233, 0.8)',
    fontSize: 10,
    fontWeight: '600',
    letterSpacing: 0.3,
  },
  pressed: {
    opacity: 0.75,
  },
});