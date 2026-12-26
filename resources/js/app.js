// simplewebauthn: Passkey-Registrierung/-Login (spatie/laravel-passkeys ruft die
// globalen Funktionen startRegistration/startAuthentication in seinen Blade-Views auf).
import { startAuthentication, startRegistration } from '@simplewebauthn/browser';
import { GridStack } from 'gridstack';
import 'gridstack/dist/gridstack.min.css';
import '../css/monthly-dashboard.css';
import { createMonthlyDashboard } from './monthly-dashboard';

window.monthlyDashboard = (layout, messages) => createMonthlyDashboard(GridStack, layout, messages);

window.startAuthentication = startAuthentication;
window.startRegistration = startRegistration;
