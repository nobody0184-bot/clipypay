const { expect } = require("chai");
const { ethers } = require("hardhat");

describe("ClipyPayTestUSDT", function () {
  let token;
  let owner;
  let recipient;
  let other;

  beforeEach(async function () {
    [owner, recipient, other] = await ethers.getSigners();

    const Token = await ethers.getContractFactory("ClipyPayTestUSDT");
    token = await Token.deploy(owner.address);
    await token.waitForDeployment();
  });

  it("uses the requested test-token name, symbol, and 18 decimals", async function () {
    expect(await token.name()).to.equal("ClipyPay Test USDT");
    expect(await token.symbol()).to.equal("cUSDT");
    expect(await token.decimals()).to.equal(18);
    expect(await token.SUPPORTED_CHAIN_ID()).to.equal(97);
  });

  it("allows only the owner to mint and emits the ERC-20 Transfer event", async function () {
    const amount = ethers.parseUnits("250", 18);

    await expect(token.mint(recipient.address, amount))
      .to.emit(token, "Transfer")
      .withArgs(ethers.ZeroAddress, recipient.address, amount);

    expect(await token.balanceOf(recipient.address)).to.equal(amount);
    await expect(token.connect(other).mint(recipient.address, amount))
      .to.be.revertedWithCustomError(token, "OwnableUnauthorizedAccount")
      .withArgs(other.address);
  });

  it("transfers tokens and emits the ERC-20 Transfer event", async function () {
    const minted = ethers.parseUnits("10", 18);
    const transferred = ethers.parseUnits("3.5", 18);

    await token.mint(owner.address, minted);

    await expect(token.transfer(recipient.address, transferred))
      .to.emit(token, "Transfer")
      .withArgs(owner.address, recipient.address, transferred);

    expect(await token.balanceOf(owner.address)).to.equal(minted - transferred);
    expect(await token.balanceOf(recipient.address)).to.equal(transferred);
  });
});
