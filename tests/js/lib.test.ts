import { describe, expect, it } from 'vitest';
import { formatarTelefone, linkWhatsApp } from '@/lib/telefone';
import { iniciais } from '@/lib/iniciais';
import { badgeOrigem, rotuloOrigem } from '@/lib/origem';
import { chaveParaBytes } from '@/lib/push';
import { buildConfigTabs } from '@/lib/configTabs';

describe('telefone', () => {
    it('formata celular e fixo, com ou sem DDI', () => {
        expect(formatarTelefone('5554991110002')).toBe('(54) 99111-0002');
        expect(formatarTelefone('54991110002')).toBe('(54) 99111-0002');
        expect(formatarTelefone('5432221111')).toBe('(54) 3222-1111');
    });

    it('devolve o original quando não reconhece', () => {
        expect(formatarTelefone('123')).toBe('123');
        expect(formatarTelefone(null)).toBe('');
    });

    it('monta o link do WhatsApp sempre com 55', () => {
        expect(linkWhatsApp('(54) 99111-0002')).toBe('https://wa.me/5554991110002');
        expect(linkWhatsApp('5554991110002')).toBe('https://wa.me/5554991110002');
        expect(linkWhatsApp('9911')).toBeNull();
    });
});

describe('iniciais', () => {
    it('ignora conectivos e o que não é letra', () => {
        expect(iniciais('Barbearia do João')).toBe('BJ');
        expect(iniciais('João (demonstração)')).toBe('JD');
        expect(iniciais('  maria ')).toBe('M');
        expect(iniciais('')).toBe('?');
    });
});

describe('origem', () => {
    it('traduz a origem do agendamento', () => {
        expect(rotuloOrigem('bot')).toBe('WhatsApp');
        expect(rotuloOrigem('pagina_publica')).toBe('Link de agendamento');
        expect(rotuloOrigem('manual')).toBe('Manual');
        expect(badgeOrigem('whatsapp')).toBe('badge-green');
    });
});

describe('push', () => {
    it('converte a chave VAPID base64url em bytes', () => {
        // "AQID_w" = bytes 1, 2, 3, 255 (base64url sem preenchimento)
        expect(Array.from(chaveParaBytes('AQID_w'))).toEqual([1, 2, 3, 255]);
    });
});

describe('abas de configuração', () => {
    const rotas = (admin: boolean) => buildConfigTabs('barbeiro', admin, { modo: 'profissional' }).map(t => t.routeName);

    it('mostra Pacotes e Equipe só para o admin', () => {
        expect(rotas(true)).toContain('tenant.pacotes.index');
        expect(rotas(true)).toContain('tenant.equipe.index');
        expect(rotas(false)).not.toContain('tenant.pacotes.index');
        expect(rotas(false)).not.toContain('tenant.equipe.index');
    });

    it('agenda só de recursos não mostra profissionais, serviços nem pacotes', () => {
        const r = buildConfigTabs('quadra', true, { modo: 'recurso', recursos: 'Quadras' });
        expect(r.find(t => t.routeName === 'tenant.recursos.index')?.label).toBe('Quadras');
        expect(r.map(t => t.routeName)).not.toContain('tenant.pacotes.index');
    });
});
