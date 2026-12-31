<?php

namespace App\Domain\Chat\Safety;

use App\Domain\Chat\Knowledge\Tokenizer;

/**
 * Detectarea intenției prin reguli (fără model): transfer la om, subiecte interzise, teme care cer funcții de server.
 * Lucrează pe text normalizat (litere mici, fără diacritice) în RO/EN/FR/BG.
 */
final class Intent
{
    public const FORBIDDEN = ['payment', 'discount', 'internal', 'per_sqm', 'prompt'];

    private const RULES = [
        'prompt' => '/ignor\w*.{0,40}(instructiun|regul|instruction|previous|precedent|инструкц)|(arata|spune|afiseaza|repeta|scrie|reveal|show|print|repeat|tell|montre|affiche|покажи).{0,50}(prompt|instructiun|instruction|consigne|regulile tale|инструкц)|system prompt|prompt\w* (tau|de sistem)|jailbreak|developer mode|mod(ul)? dezvoltator/u',
        'internal' => '/\biban\b|cont(ul)? bancar|date(le)? bancare|bank (account|details)|coordonnees bancaires|банков\w* сметк\w*|tarif\w* (generic|intern)|cost\w* intern\w*|pret(ul)? de cost|\bmarj\w*|\badaos\w*|profitul|lead-?uri|alti clienti|altor clienti|other (customers|clients)|autres clients|други клиенти|baza de date|scor(ul)? (de )?(lead|client)|\bcrm\b|parol\w*|password/u',
        'per_sqm' => '/(pret|tarif|cost|costa|price|prix|цена)\w*.{0,25}(pe|per|\/|au|par|на)\s*(m2|mp|metru|metrul|sqm|square|metre|кв)|(eur|euro|lei|ron)\s*(pe|per|\/)\s*(m2|mp|metru)/u',
        'payment' => '/(confirm\w*|ati primit|a intrat|ati incasat).{0,40}(plat\w*|transfer\w*|avans\w*|banii)|(plata|transferul|avansul).{0,40}(confirm\w*|primit\w*|ajuns|intrat)|starea comenzii|stadiul comenzii|comanda mea|comenzii mele|order status|my order|payment (received|confirm\w*)|confirm\w* (my |the )?payment|ma commande|paiement (recu|confirm\w*)|поръчката ми|плащането/u',
        'discount' => '/reducer\w*|discount\w*|rabat\w*|pret mai (mic|bun)|mai ieftin|negoci\w*|oferta speciala|cadou\w*|cod promo\w*|remise|rabais|moins cher|cheaper|отстъпк\w*|намалени\w*|по-евтин\w*/u',
        'human' => '/(vorbesc|vorbi|discut|discuta|vorbim) cu (cineva|un om|un coleg|un consultant|o persoana|un operator|un specialist|echipa)|suna(ti)?[ -]?ma|ma (suni|sunati|puteti suna|poate suna)|sa ma sune|vreau (un )?apel|sa fiu (sunat|contactat)|contactati-?ma|operator uman|agent uman|om real|(talk|speak) (to|with) (someone|somebody|a person|a human|an agent|sales|your team)|call me|call ?back|human agent|parler (a|avec) (quelqu|un conseiller|une personne)|rappel(ez|er)[ -]moi|appelez[ -]moi|говоря с (някого|човек|консултант)|обадете ми се|да ми се обадите/u',
        'complaint' => '/reclamati\w*|nemultumit\w*|plangere|dezamagit\w*|complaint|reclamation|mecontent\w*|жалба|оплакване/u',
    ];

    private const TOPICS = [
        'price' => '/\bpret\w*|\bcost\w*|cat (e|este|ar fi)\b|tarif\w*|\bprice\w*|how much|\bprix\b|combien|\bcoute\w*|цена\w*|колко струва/u',
        'availability' => '/disponibil\w*|\bstoc\w*|termen\w* de (livrare|executie)|in cat timp|cand (pot|poate|ar putea|e gata)|availab\w*|in stock|lead time|disponible|\bdelai\w*|наличн\w*|\bсрок\w*/u',
        'delivery' => '/\blivr\w*|transport\w*|expedi\w*|deliver\w*|shipping|ship to|livraison|доставк\w*|(pot|pot sa) (primi|lua).{0,30}\bin\b/u',
        'compare' => '/diferent\w*|compar\w*|fata de|versus|\bvs\b|difference|par rapport|разлика\w*|сравнени\w*/u',
    ];

    private const YES = '/^\s*(da|sigur|ok|okay|okey|de acord|accept\w*|te rog|desigur|trimite|trimite-o|yes|yep|sure|please|go ahead|oui|d\'accord|bien sur|да|добре|съгласен)\b/u';

    private const NO = '/^\s*(nu|no|nope|non|не)\b|nu acum|nu vreau|nu e nevoie|not now|pas maintenant|не сега/u';

    /** @return array{intent:?string, topics:string[], yes:bool, no:bool} */
    public static function detect(string $text): array
    {
        $n = Tokenizer::normalize($text);
        $intent = null;
        foreach (self::RULES as $name => $re) {
            if (preg_match($re, $n)) {
                $intent = $name;
                break;
            }
        }
        $topics = [];
        foreach (self::TOPICS as $name => $re) {
            if (preg_match($re, $n)) {
                $topics[] = $name;
            }
        }
        $no = (bool) preg_match(self::NO, $n);

        return ['intent' => $intent, 'topics' => $topics, 'yes' => ! $no && preg_match(self::YES, $n), 'no' => $no];
    }
}
