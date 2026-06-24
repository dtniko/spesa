import StoreCard from './StoreCard'

export default function ResultsView({ results, items }) {
  const { results: stores, total_stores_checked } = results

  if (stores.length === 0) {
    return (
      <section className="results-section">
        <h2>Risultati</h2>
        <div className="no-results">
          <p>😔 Nessuna promozione trovata per i prodotti nella tua lista.</p>
          <p>Prova con prodotti diversi o seleziona un'altra città.</p>
        </div>
      </section>
    )
  }

  const best = stores[0]
  const allFound = best.matched_count === items.length

  return (
    <section className="results-section">
      <div className="results-header">
        <h2>Risultati</h2>
        <p className="results-meta">
          {total_stores_checked} supermercati analizzati · {stores.length} con almeno un'offerta corrispondente
        </p>
      </div>

      {allFound && (
        <div className="best-banner">
          🏆 <strong>{best.store.name}</strong> ha tutte le {items.length} offerte che cerchi!
        </div>
      )}

      <div className="store-list">
        {stores.map((r, i) => (
          <StoreCard
            key={r.store.id}
            result={r}
            rank={i + 1}
            totalItems={items.length}
          />
        ))}
      </div>
    </section>
  )
}
