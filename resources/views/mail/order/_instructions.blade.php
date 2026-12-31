@php
    // Sumele vin din snapshotul luat la plasarea comenzii (payloadul outbox), nu din starea de la trimitere (QA M5).
    $bank = $order->bank_snapshot;
    $a = $order->amountsFor($payload ?? []);
    $due = \App\Support\Money::of($a['due_now_minor'], $a['currency']);
    $byContract = ($a['balance_mode'] ?? 'ledger') === 'contract';
    $until = ($a['fulfillment_status'] ?? null) === 'reserved' && ! empty($a['reserved_until']) ? \Illuminate\Support\Carbon::parse($a['reserved_until']) : null;
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border:2px solid #173F2D;border-radius:10px;margin:16px 0;font-size:15px">
  @foreach([
      __('Beneficiar') => $bank['beneficiary'],
      __('Banca') => $bank['bank_name'],
      'IBAN' => trim(chunk_split($bank['iban'], 4, ' ')),
      'SWIFT / BIC' => $bank['swift'] ?? null,
      __('Moneda') => $a['currency'],
      __('Suma de virat acum') => $due->format($l, true),
      __('Referința obligatorie') => $order->payment_reference,
      __('Scadența') => $until ? $until->timezone($tz)->format('d.m.Y, H:i').' ('.__('ora României').')' : null,
      __('Sold după această plată') => $byContract ? null : \App\Support\Money::of($a['balance_after_minor'], $a['currency'])->format($l, true),
      __('Restul de plată') => $byContract ? __('Se achită conform contractului, după scăderea avansului.') : null,
  ] as $k => $v)
  @if($v !== null && $v !== '')
  <tr><td style="padding:9px 14px;color:#56615A;border-bottom:1px solid #DCE5DD;width:42%">{{ $k }}</td><td style="padding:9px 14px;font-weight:bold;border-bottom:1px solid #DCE5DD">{{ $v }}</td></tr>
  @endif
  @endforeach
</table>
<p><strong>{{ __('Scrie referința exact așa la „detalii plată”.') }}</strong> {{ __('Fără ea nu putem asocia transferul cu comanda ta.') }}</p>
