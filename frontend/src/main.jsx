import { createRoot } from 'react-dom/client';
import App from './App';
import { AuthProvider } from './auth';
import { UiProvider } from './ui';
import './styles.css';

// StrictMode is intentionally not used: photo previews use object URLs that must not be revoked twice in development.
createRoot(document.getElementById('root')).render(
  <UiProvider><AuthProvider><App /></AuthProvider></UiProvider>
);
