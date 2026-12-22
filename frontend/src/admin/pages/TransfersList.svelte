<script lang="ts">
  import { api } from '../../lib/api';
  import { userMessage } from '../../lib/errors';
  import { formatBytes, formatDate, normalize, plural } from '../../lib/format';
  import { followLink } from '../../lib/router.svelte';
  import PageHead from '../components/PageHead.svelte';
  import { current } from '../current.svelte';
  import { isDemo } from '../session';
  import { daysLeft, expiresIn, SOON_DAYS, STATE_LABELS, STATE_PILLS } from '../transfers/format';
  import { transferUploads } from '../transfers/transferUploads.svelte';
  import type { TransferState, TransferSummary } from '../types';

  let transfers = $state<TransferSummary[] | null>(null);
  let error = $state('');
  let query = $state('');
  let stateFilter = $state<'' | TransferState>('');
  let authorFilter = $state('');

  const authors = $derived([...new Set((transfers ?? []).map((t) => t.author.name))].sort((a, b) => a.localeCompare(b, 'fr')));
  const visible = $derived(
    (transfers ?? []).filter((t) => {
      if (stateFilter && t.state !== stateFilter) return false;
      if (authorFilter && t.author.name !== authorFilter) return false;
      const q = normalize(query.trim());
      return q === '' || normalize(t.title).includes(q) || t.fileNames.some((name) => normalize(name).includes(q));
    }),
  );

  $effect(() => {
    void transferUploads.completed;
    api<TransferSummary[]>('GET', '/api/admin/transfers')
      .then((list) => (transfers = list))
      .catch((e) => (error = userMessage(e, 'Chargement impossible.')));
  });

  function progress(t: TransferSummary): number {
    const job = transferUploads.jobFor(t.id);
    const sent = job ? job.sent : t.bytesReceived;
    return t.size === 0 ? 1 : Math.min(1, sent / t.size);
  }
</script>

<PageHead eyebrow="Fichiers" title="Transferts">
  {#snippet actions()}
    {#if !isDemo(current.session)}
      <a class="btn btn--primary btn--icon-plus can-edit" href="/admin/transfers/new" onclick={followLink}>Nouveau transfert</a>
    {/if}
  {/snippet}
</PageHead>

{#if error}
  <p class="form-error" role="alert">{error}</p>
{:else if transfers === null}
  <p class="loading">Chargement…</p>
{:else if transfers.length === 0}
  <div class="empty">
    <p class="empty__title">Aucun transfert</p>
    <p class="empty__text">
      Envoyez des fichiers lourds (rushes, exports, sous-titres) par un simple lien, valable 30 jours.
      Le destinataire les télécharge sans compte, sur une page à vos couleurs.
    </p>
  </div>
{:else}
  <div class="toolbar">
    <div class="search">
      <label class="visually-hidden" for="transfers-search">Rechercher un transfert ou un fichier</label>
      <input id="transfers-search" type="search" placeholder="Rechercher un titre ou un fichier…" bind:value={query} />
    </div>
    <label class="visually-hidden" for="transfers-state">État</label>
    <select class="select" id="transfers-state" bind:value={stateFilter}>
      <option value="">Tous les états</option>
      {#each Object.entries(STATE_LABELS) as [value, label] (value)}
        <option {value}>{label}</option>
      {/each}
    </select>
    {#if authors.length > 1}
      <label class="visually-hidden" for="transfers-author">Auteur</label>
      <select class="select" id="transfers-author" bind:value={authorFilter}>
        <option value="">Tous les auteurs</option>
        {#each authors as name (name)}
          <option value={name}>{name}</option>
        {/each}
      </select>
    {/if}
  </div>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr><th>Transfert</th><th>État</th><th>Échéance</th><th>Téléch.</th><th>Fichiers</th><th>Poids</th><th>Auteur</th><th>Envoyé le</th></tr>
      </thead>
      <tbody>
        {#each visible as t (t.id)}
          <tr>
            <td><a class="table__main" href="/admin/transfers/{t.id}" onclick={followLink}>{t.title}</a></td>
            <td><span class="pill {STATE_PILLS[t.state]}">{STATE_LABELS[t.state]}</span></td>
            <td>
              {#if t.state === 'active' || t.state === 'disabled'}
                <span class={{ soon: t.expiresAt !== null && daysLeft(t.expiresAt) < SOON_DAYS }}>{t.expiresAt ? expiresIn(t.expiresAt) : ''}</span>
              {:else if t.state === 'uploading'}
                <span class="muted">{Math.floor(progress(t) * 100)} % reçus</span>
              {:else}
                <span class="muted">{t.expiresAt ? formatDate(t.expiresAt) : '—'}</span>
              {/if}
            </td>
            <td class="table__num">{t.downloads}</td>
            <td class="table__num">{t.fileCount}</td>
            <td class="table__num">{formatBytes(t.size)}</td>
            <td>{t.author.name}</td>
            <td class="muted">{t.sentAt ? formatDate(t.sentAt) : '—'}</td>
          </tr>
        {:else}
          <tr><td colspan="8" class="muted">Aucun transfert ne correspond à ces critères.</td></tr>
        {/each}
      </tbody>
    </table>
  </div>
  <p class="muted count">{plural(transfers.length, 'transfert')}</p>
{/if}

<style>
  .count {
    margin-top: 12px;
    font-size: 13px;
  }

  .soon {
    color: color-mix(in srgb, var(--status-refused) var(--status-ink, 100%), var(--text));
    font-weight: 600;
  }

  /* Téléphone : le transfert, son état et son échéance. */
  @media (max-width: 600px) {
    .table th:nth-child(4),
    .table td:nth-child(4):not([colspan]),
    .table th:nth-child(5),
    .table td:nth-child(5):not([colspan]),
    .table th:nth-child(6),
    .table td:nth-child(6):not([colspan]),
    .table th:nth-child(7),
    .table td:nth-child(7):not([colspan]),
    .table th:nth-child(8),
    .table td:nth-child(8):not([colspan]) {
      display: none;
    }
  }
</style>
