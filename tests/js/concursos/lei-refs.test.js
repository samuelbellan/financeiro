import { describe, it, expect } from 'vitest';
import {
    encontrarReferencias,
    localizarDispositivoIndices,
    resolverSiglaLei,
    rotuloAlvos,
} from '../../../resources/js/concursos/lei-refs-parser.js';

describe('lei-refs-parser: encontrarReferencias (Lei 14.133)', () => {
    it('detecta o exemplo do art. 75 § 4º: "incisos I e II do caput deste artigo"', () => {
        const texto = '§ 4º As contratações de que tratam os incisos I e II do caput deste artigo serão preferencialmente pagas por meio de cartão de pagamento.';
        const refs = encontrarReferencias(texto, { lei: 'lei14133', art: '75', par: '4' });

        expect(refs).toHaveLength(1);
        expect(refs[0].texto).toBe('incisos I e II do caput deste artigo');
        expect(refs[0].alvos).toEqual([
            { lei: 'lei14133', art: '75', caput: true, inc: 'I' },
            { lei: 'lei14133', art: '75', caput: true, inc: 'II' },
        ]);
    });

    it('detecta alínea com cadeia completa no art. 75 § 5º', () => {
        const texto = '§ 5º A dispensa prevista na alínea “c” do inciso IV do caput deste artigo, quando aplicada a obras e serviços de engenharia, seguirá procedimentos especiais.';
        const refs = encontrarReferencias(texto, { lei: 'lei14133', art: '75', par: '5' });

        expect(refs).toHaveLength(1);
        expect(refs[0].texto).toBe('alínea “c” do inciso IV do caput deste artigo');
        expect(refs[0].alvos).toEqual([
            { lei: 'lei14133', art: '75', caput: true, inc: 'IV', al: 'c' },
        ]);
    });

    it('detecta múltiplas referências no mesmo parágrafo (art. 75 § 6º)', () => {
        const texto = '§ 6º Para os fins do inciso VIII do caput deste artigo, considera-se emergencial a contratação, observados os valores na forma do art. 23 desta Lei.';
        const refs = encontrarReferencias(texto, { lei: 'lei14133', art: '75', par: '6' });

        expect(refs).toHaveLength(2);
        expect(refs[0].texto).toBe('inciso VIII do caput deste artigo');
        expect(refs[0].alvos).toEqual([{ lei: 'lei14133', art: '75', caput: true, inc: 'VIII' }]);
        expect(refs[1].texto).toBe('art. 23 desta Lei');
        expect(refs[1].alvos).toEqual([{ lei: 'lei14133', art: '23' }]);
    });

    it('detecta referência a parágrafo do próprio artigo (art. 75 § 7º)', () => {
        const texto = '§ 7º Não se aplica o disposto no § 1º deste artigo às contratações de até R$ 8.000,00.';
        const refs = encontrarReferencias(texto, { lei: 'lei14133', art: '75', par: '7' });

        expect(refs).toHaveLength(1);
        expect(refs[0].texto).toBe('§ 1º deste artigo');
        expect(refs[0].alvos).toEqual([{ lei: 'lei14133', art: '75', par: '1' }]);
    });

    it('detecta referência a outra lei com incisos (Lei 12.850/2013 no art. 75 IV l)', () => {
        const texto = 'l) serviços especializados destinados ao rastreamento e à obtenção de provas previstas nos incisos II e V do caput do art. 3º da Lei nº 12.850, de 2 de agosto de 2013, quando houver necessidade.';
        const refs = encontrarReferencias(texto, { lei: 'lei14133', art: '75', inc: 'IV' });

        expect(refs).toHaveLength(1);
        expect(refs[0].texto).toBe('incisos II e V do caput do art. 3º da Lei nº 12.850, de 2 de agosto de 2013');
        expect(refs[0].alvos).toEqual([
            { lei: 'lei12850', art: '3', caput: true, inc: 'II' },
            { lei: 'lei12850', art: '3', caput: true, inc: 'V' },
        ]);
    });

    it('detecta múltiplos artigos de outra lei (Lei 10.973/2004 no art. 75 V)', () => {
        const texto = 'V - para contratação com vistas ao cumprimento do disposto nos arts. 3º, 3º-A, 4º, 5º e 20 da Lei nº 10.973, de 2 de dezembro de 2004, observados os princípios.';
        const refs = encontrarReferencias(texto, { lei: 'lei14133', art: '75', inc: 'V' });

        expect(refs).toHaveLength(1);
        expect(refs[0].alvos).toEqual([
            { lei: 'lei10973', art: '3' },
            { lei: 'lei10973', art: '3-A' },
            { lei: 'lei10973', art: '4' },
            { lei: 'lei10973', art: '5' },
            { lei: 'lei10973', art: '20' },
        ]);
    });

    it('detecta referência à Constituição Federal (art. 1º)', () => {
        const texto = 'Art. 1º Esta Lei estabelece normas gerais, observado o disposto no caput do art. 37 da Constituição Federal.';
        const refs = encontrarReferencias(texto, { lei: 'lei14133', art: '1' });

        expect(refs).toHaveLength(1);
        expect(refs[0].texto).toBe('caput do art. 37 da Constituição Federal');
        expect(refs[0].alvos).toEqual([{ lei: 'cf', art: '37', caput: true }]);
    });

    it('detecta "alíneas deste inciso" usando o contexto do inciso atual', () => {
        const texto = 'd) nos casos das alíneas “a”, “b” e “c” deste inciso;';
        const refs = encontrarReferencias(texto, { lei: 'lei14133', art: '55', inc: 'I' });

        expect(refs).toHaveLength(1);
        expect(refs[0].alvos).toEqual([
            { lei: 'lei14133', art: '55', caput: true, inc: 'I', al: 'a' },
            { lei: 'lei14133', art: '55', caput: true, inc: 'I', al: 'b' },
            { lei: 'lei14133', art: '55', caput: true, inc: 'I', al: 'c' },
        ]);
    });

    it('detecta "inciso XII deste caput" e "incisos ... do § 1º deste artigo"', () => {
        const t1 = 'XVI - em parcerias, nos termos do inciso XII deste caput, criada anteriormente.';
        const r1 = encontrarReferencias(t1, { lei: 'lei14133', art: '75', inc: 'XVI' });
        expect(r1).toHaveLength(1);
        expect(r1[0].alvos).toEqual([{ lei: 'lei14133', art: '75', caput: true, inc: 'XII' }]);

        const t2 = '§ 2º Deverá conter os incisos I, IV e VI do § 1º deste artigo.';
        const r2 = encontrarReferencias(t2, { lei: 'lei14133', art: '18', par: '2' });
        expect(r2).toHaveLength(1);
        expect(r2[0].alvos).toEqual([
            { lei: 'lei14133', art: '18', par: '1', inc: 'I' },
            { lei: 'lei14133', art: '18', par: '1', inc: 'IV' },
            { lei: 'lei14133', art: '18', par: '1', inc: 'VI' },
        ]);
    });

    it('não transforma o próprio rótulo inicial do artigo ou parágrafo em link', () => {
        const t = 'Art. 75. É dispensável a licitação:';
        expect(encontrarReferencias(t, { lei: 'lei14133', art: '75' })).toEqual([]);
    });
});

describe('lei-refs-parser: localizarDispositivoIndices', () => {
    const art75 = [
        'Art. 75. É dispensável a licitação:',
        'I - para contratação que envolva valores inferiores a R$ 100.000,00...',
        'II - para contratação que envolva valores inferiores a R$ 50.000,00...',
        'IV - para contratação que tenha por objeto:',
        'a) bens, componentes...',
        'b) bens, serviços...',
        'c) produtos para pesquisa e desenvolvimento...',
        '§ 1º Para fins de aferição dos valores...',
        'I - o somatório do que for despendido no exercício financeiro;',
        'II - o somatório da despesa realizada com objetos de mesma natureza.',
        '§ 4º As contratações de que tratam os incisos I e II do caput deste artigo...',
    ];

    it('localiza incisos I e II do caput sem confundir com incisos I e II do § 1º', () => {
        expect(localizarDispositivoIndices(art75, { caput: true, inc: 'I' }).indices).toEqual([1]);
        expect(localizarDispositivoIndices(art75, { caput: true, inc: 'II' }).indices).toEqual([2]);
    });

    it('localiza incisos I e II do § 1º com contexto do § 1º', () => {
        const res = localizarDispositivoIndices(art75, { par: '1', inc: 'II' });
        expect(res.indices).toEqual([9]);
        expect(res.contexto).toEqual([7]);
    });

    it('localiza alínea c do inciso IV do caput com contexto do inciso IV', () => {
        const res = localizarDispositivoIndices(art75, { caput: true, inc: 'IV', al: 'c' });
        expect(res.indices).toEqual([6]);
        expect(res.contexto).toEqual([3]);
    });

    it('localiza o § 1º inteiro (incluindo seus incisos)', () => {
        const res = localizarDispositivoIndices(art75, { par: '1' });
        expect(res.indices).toEqual([7, 8, 9]);
    });

    it('localiza apenas o caput', () => {
        const res = localizarDispositivoIndices(art75, { caput: true });
        expect(res.indices).toEqual([0]);
    });
});

describe('lei-refs-parser: resolverSiglaLei e rotuloAlvos', () => {
    it('resolve siglas de normas externas', () => {
        expect(resolverSiglaLei('da Constituição Federal')).toBe('cf');
        expect(resolverSiglaLei('da Lei Complementar nº 123, de 14 de dezembro de 2006')).toBe('lcp123');
        expect(resolverSiglaLei('da Lei nº 12.850, de 2 de agosto de 2013')).toBe('lei12850');
        expect(resolverSiglaLei('do Decreto-Lei nº 4.657, de 4 de setembro de 1942')).toBe('del4657');
    });

    it('gera rótulos legíveis', () => {
        expect(rotuloAlvos([
            { lei: 'lei14133', art: '75', caput: true, inc: 'I' },
            { lei: 'lei14133', art: '75', caput: true, inc: 'II' },
        ])).toBe('Art. 75, incisos I, II');

        expect(rotuloAlvos([
            { lei: 'cf', art: '37', caput: true },
        ], 'CF')).toBe('CF · Art. 37, caput');
    });
});

describe('lei-refs-parser: padrões específicos do CTN', () => {
    it('detecta "artigo" e "artigos" por extenso (CTN art. 97 e art. 90)', () => {
        const r1 = encontrarReferencias('II - a majoração de tributos, ressalvado o disposto nos artigos 21, 26, 39, 57 e 65;', { lei: 'ctn', art: '97', inc: 'II' });
        expect(r1).toHaveLength(1);
        expect(r1[0].alvos.map(a => a.art)).toEqual(['21', '26', '39', '57', '65']);

        const r2 = encontrarReferencias('Art. 90. O limite previsto no artigo 88, será estabelecido:', { lei: 'ctn', art: '90' });
        expect(r2).toHaveLength(1);
        expect(r2[0].alvos).toEqual([{ lei: 'ctn', art: '88' }]);
    });

    it('detecta referências relativas "artigo/parágrafo/inciso/alínea anterior"', () => {
        const rArt = encontrarReferencias('Art. 36. Ressalvado o disposto no artigo anterior:', { lei: 'ctn', art: '36', artAnterior: '35' });
        expect(rArt).toHaveLength(1);
        expect(rArt[0].alvos).toEqual([{ lei: 'ctn', art: '35' }]);

        const rPar = encontrarReferencias('§ 2º A lei municipal pode considerar urbanas as áreas referidas no parágrafo anterior.', { lei: 'ctn', art: '32', par: '2' });
        expect(rPar).toHaveLength(1);
        expect(rPar[0].alvos).toEqual([{ lei: 'ctn', art: '32', par: '1' }]);

        const rInc = encontrarReferencias('II - de proventos não compreendidos no inciso anterior.', { lei: 'ctn', art: '43', inc: 'II' });
        expect(rInc).toHaveLength(1);
        expect(rInc[0].alvos).toEqual([{ lei: 'ctn', art: '43', caput: true, inc: 'I' }]);

        const rAl = encontrarReferencias('b) no caso da alínea anterior, o preço corrente da mercadoria.', { lei: 'ctn', art: '47', inc: 'II', al: 'b' });
        expect(rAl).toHaveLength(1);
        expect(rAl[0].alvos).toEqual([{ lei: 'ctn', art: '47', caput: true, inc: 'II', al: 'a' }]);
    });

    it('resolve "inciso IV" dentro de § 1º sem incisos caindo para o caput (CTN art. 9º § 1º)', () => {
        const art9 = [
            'Art. 9º É vedado à União, aos Estados, ao Distrito Federal e aos Municípios:',
            'IV - cobrar imposto sobre:',
            'a) o patrimônio, a renda ou os serviços uns dos outros;',
            '§ 1º O disposto no inciso IV não exclui a atribuição, por lei, às entidades nele referidas.',
        ];
        const refs = encontrarReferencias(art9[3], { lei: 'ctn', art: '9', par: '1' });
        expect(refs).toHaveLength(1);
        const loc = localizarDispositivoIndices(art9, refs[0].alvos[0]);
        expect(loc.indices).toEqual([1, 2]);
    });

    it('detecta alínea com vírgula antes de "do inciso" e intervalo com letras (CTN art. 82 e 211-B)', () => {
        const r1 = encontrarReferencias('II - o rateio da parcela prevista na alínea c, do inciso I, pelos imóveis.', { lei: 'ctn', art: '82', inc: 'II' });
        expect(r1).toHaveLength(1);
        expect(r1[0].alvos).toEqual([{ lei: 'ctn', art: '82', caput: true, inc: 'I', al: 'c' }]);

        const r2 = encontrarReferencias('Art. 211-B. Aplicam-se os arts. 208-A a 208-D desta Lei.', { lei: 'ctn', art: '211-B' });
        expect(r2).toHaveLength(1);
        expect(r2[0].alvos.map(a => a.art)).toEqual(['208-A', '208-B', '208-C', '208-D']);
    });

    it('detecta "item II deste artigo" (CTN art. 91)', () => {
        const r = encontrarReferencias('§ 2º A distribuição da parcela a que se refere o item II deste artigo.', { lei: 'ctn', art: '91', par: '2' });
        expect(r).toHaveLength(1);
        expect(r[0].alvos[0]).toMatchObject({ lei: 'ctn', art: '91', inc: 'II' });
    });

    it('detecta "desta Lei Complementar" e parágrafos com letra (§ 4º-A) em LC 87 e LC 123', () => {
        const r1 = encontrarReferencias('Art. 20-A. Nas hipóteses dos incisos XIV e XVI do caput do art. 12 desta Lei Complementar, o crédito será devido.', { lei: 'lc87', art: '20-A' });
        expect(r1).toHaveLength(1);
        expect(r1[0].texto).toBe('incisos XIV e XVI do caput do art. 12 desta Lei Complementar');
        expect(r1[0].alvos).toEqual([
            { lei: 'lc87', art: '12', caput: true, inc: 'XIV' },
            { lei: 'lc87', art: '12', caput: true, inc: 'XVI' },
        ]);

        const art = [
            'Art. 2º O tratamento diferenciado...',
            '§ 4º Os comitês...',
            '§ 4º-A. As deliberações do CGSN serão tomadas por 3/4.',
            '§ 5º Observado o disposto no § 4º-A deste artigo.',
        ];
        const r2 = encontrarReferencias(art[3], { lei: 'lc123', art: '2', par: '5' });
        expect(r2).toHaveLength(1);
        expect(r2[0].alvos).toEqual([{ lei: 'lc123', art: '2', par: '4-A' }]);
        expect(localizarDispositivoIndices(art, r2[0].alvos[0]).indices).toEqual([2]);
    });

    it('detecta padrões da Constituição Federal ("art. 5º, VIII", "art. 34, IV, d", "desta Constituição")', () => {
        const r1 = encontrarReferencias('II - nos termos do art. 5º, VIII, e do art. 34, IV, d, desta Constituição.', { lei: 'cf', art: '36', inc: 'II' });
        expect(r1).toHaveLength(2);
        expect(r1[0].texto).toBe('art. 5º, VIII');
        expect(r1[0].alvos).toEqual([{ lei: 'cf', art: '5', caput: true, inc: 'VIII' }]);
        expect(r1[1].texto).toBe('art. 34, IV, d, desta Constituição');
        expect(r1[1].alvos).toEqual([{ lei: 'cf', art: '34', caput: true, inc: 'IV', al: 'd' }]);

        const r2 = encontrarReferencias('§ 1º Observado o disposto no art. 37, § 6º, e no art. 77 desta Constituição.', { lei: 'cf', art: '28', par: '1' });
        expect(r2).toHaveLength(2);
        expect(r2[0].alvos).toEqual([{ lei: 'cf', art: '37', par: '6' }]);
        expect(r2[1].alvos).toEqual([{ lei: 'cf', art: '77' }]);
    });
});
