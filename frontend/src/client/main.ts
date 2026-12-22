import '../styles/base.css';
import { mount } from 'svelte';
import { readBoot } from '../lib/boot';
import TransferApp from '../transfer/TransferApp.svelte';
import ClientApp from './ClientApp.svelte';

const target = document.getElementById('app');
if (!target) {
  throw new Error('Missing #app');
}
const { page } = readBoot<{ page: string }>();
// The download page of a transfer has its own layout (full-screen background, §5.18).
mount(page === 'transfer' || page === 'transferExpired' ? TransferApp : ClientApp, { target });
