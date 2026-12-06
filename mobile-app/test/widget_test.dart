import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:inbill_mobile/screens/splash_screen.dart';

void main() {
  testWidgets('Splash menampilkan merek InBill', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: SplashScreen()));

    expect(find.text('InBill'), findsOneWidget);
    expect(find.byType(SplashScreen), findsOneWidget);
  });
}
